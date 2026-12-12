<?php

namespace App\Filament\Resources;

use App\Filament\Resources\InvoiceResource\Pages\ListInvoices;
use App\Filament\StaffUser;
use App\Filament\XlsxDownload;
use App\Modules\Payment\Invoice;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class InvoiceResource extends Resource
{
    protected static ?string $model = Invoice::class;

    protected static string|\UnitEnum|null $navigationGroup = 'Sales';

    protected static ?string $navigationLabel = 'Invoices & revenue';

    public static function canViewAny(): bool
    {
        $staff = Filament::auth()->user();

        return $staff instanceof StaffUser && $staff->allows('brand_admin', 'finance');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('invoices.brand_id', Filament::auth()->user()?->brand_id ?? 0)
            ->with('order.user.profile')->join('orders', 'orders.id', '=', 'invoices.order_id')
            ->whereColumn('orders.brand_id', 'invoices.brand_id')->where('orders.status', 'paid')->select('invoices.*', 'orders.amount_minor')
            ->addSelect([
                'upi_app' => \Illuminate\Support\Facades\DB::table('payments')->select('upi_app')->whereColumn('order_id', 'orders.id')->limit(1),
                'payment_mode' => \Illuminate\Support\Facades\DB::table('payments')->select('payment_mode')->whereColumn('order_id', 'orders.id')->limit(1),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('row')->label('Sl. no.')->rowIndex(),
            TextColumn::make('number')->label('Invoice ID')->state(fn (Invoice $record) => $record->number())
                ->searchable(query: function (Builder $query, string $search): void {
                    if (preg_match('/\A(?:TN-INV-)?([0-9]+)\z/i', trim($search), $match)) {
                        $query->where('invoices.order_id', (int) $match[1]);
                    } else {
                        $query->whereRaw('1 = 0');
                    }
                }),
            TextColumn::make('order.user.profile.display_name')->label('Profile name')->searchable()->placeholder('Not provided'),
            TextColumn::make('order.product_name')->label('Package')->searchable(),
            TextColumn::make('order.kind')->label('Type')->formatStateUsing(fn ($state) => ucfirst($state)),
            TextColumn::make('payment_label')->label('Payment mode')->state(self::paymentLabel(...)),
            TextColumn::make('invoice_status')->label('Invoice status')->badge()->state(fn (Invoice $record) => $record->voided_at ? 'Voided' : 'Issued'),
            TextColumn::make('amount_minor')->label('Paid amount')->money('INR', divideBy: 100)
                ->summarize(Sum::make()->label('Gross verified receipts')->money('INR', divideBy: 100)),
            TextColumn::make('issued_at')->label('Issued (IST)')->dateTime(timezone: 'Asia/Kolkata')->sortable(),
        ])->defaultSort('issued_at', 'desc')->filters([
            SelectFilter::make('kind')->label('Type')->options(['membership' => 'Membership', 'boost' => 'Boost', 'astrology' => 'Astrology'])->attribute('orders.kind'),
            SelectFilter::make('method')->options(['offline' => 'UPI / offline', 'cashfree' => 'Cashfree', 'manual_boost' => 'Manual boost', 'manual_membership' => 'Manual membership'])->attribute('orders.method'),
            Filter::make('dates')->schema([DatePicker::make('from'), DatePicker::make('to')])
                ->query(fn (Builder $query, array $data): Builder => $query
                    ->when($data['from'] ?? null, fn ($q, $date) => $q->where('invoices.issued_at', '>=', \Carbon\CarbonImmutable::parse($date, 'Asia/Kolkata')->startOfDay()->utc()))
                    ->when($data['to'] ?? null, fn ($q, $date) => $q->where('invoices.issued_at', '<', \Carbon\CarbonImmutable::parse($date, 'Asia/Kolkata')->startOfDay()->addDay()->utc()))),
        ])->headerActions([
            Action::make('add')->label('Add invoice')->schema([TextInput::make('request')->label('Verified request ID')->required()->maxLength(26)])
                ->action(function (array $data): void {
                    abort_unless(self::canViewAny(), 403);
                    $query = \App\Modules\Payment\Order::where('brand_id', Filament::auth()->user()->brand_id)->where('status', 'paid');
                    \App\Modules\Payment\Order::searchRequest($query, $data['request']);
                    $order = $query->first();
                    if (! $order || Invoice::where('order_id', $order->id)->exists()) {
                        throw \Illuminate\Validation\ValidationException::withMessages(['request' => 'Enter a verified request that does not already have an invoice.']);
                    }
                    Invoice::issue($order);
                }),
            Action::make('export')->label('Export filtered Excel')->action(function (ListInvoices $livewire) {
                abort_unless(self::canViewAny(), 403);

                return XlsxDownload::make('verified-revenue', ['Invoice', 'Request', 'Profile name', 'Package', 'Type', 'Payment mode', 'Amount (INR)', 'Issued (IST)', 'Invoice status'],
                    $livewire->getFilteredSortedTableQuery()->lazy(), fn (Invoice $invoice) => [
                        $invoice->number(), $invoice->order->requestNumber(), $invoice->order->user->profile?->display_name, $invoice->order->product_name, $invoice->order->kind,
                        self::paymentLabel($invoice), $invoice->amount_minor / 100, $invoice->issued_at->copy()->timezone('Asia/Kolkata')->format('Y-m-d H:i:s'),
                        $invoice->voided_at ? 'Voided' : 'Issued',
                    ]);
            }),
        ])->recordActions([
            Action::make('view')->label('View invoice')->icon('heroicon-o-eye')
                ->url(fn (Invoice $record) => route('filament.moderation.invoice.preview', ['invoice' => $record->id]))->openUrlInNewTab(),
            Action::make('edit-billing')->label('Edit billing name')->visible(fn (Invoice $record) => ! $record->voided_at)
                ->fillForm(fn (Invoice $record) => ['billing_name' => $record->billing_name])
                ->schema([TextInput::make('billing_name')->maxLength(150)])
                ->action(fn (Invoice $record, array $data) => self::modify($record, ['billing_name' => $data['billing_name'] ?? null])),
            Action::make('void')->label('Void invoice')->color('danger')->visible(fn (Invoice $record) => ! $record->voided_at)
                ->modalDescription('The record stays in the audit trail. Voiding does not refund the payment or cancel the package.')
                ->schema([TextInput::make('reason')->required()->maxLength(255)])
                ->action(fn (Invoice $record, array $data) => self::modify($record, ['voided_at' => now(), 'void_reason' => $data['reason']])),
            Action::make('pdf')->label('Download PDF')->action(function (Invoice $record) {
                abort_unless(self::canViewAny(), 403);
                $invoice = self::getEloquentQuery()->findOrFail($record->id);

                return response()->streamDownload(fn () => print($invoice->pdf()), $invoice->number().'.pdf', [
                    'Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store',
                ]);
            }),
        ]);
    }

    public function preview(int $invoice): \Illuminate\Http\Response
    {
        abort_unless(self::canViewAny(), 403);
        $record = self::getEloquentQuery()->findOrFail($invoice);

        return response($record->pdf(), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$record->number().'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private static function paymentLabel(Invoice $record): string
    {
        return \App\Modules\Payment\Orders::UPI_APPS[$record->upi_app ?? '']
            ?? \App\Modules\Payment\ManualPaymentRequests::MODES[$record->payment_mode ?? '']
            ?? ($record->order->method === 'cashfree' ? 'Cashfree' : 'Offline (mode not recorded)');
    }

    private static function modify(Invoice $record, array $changes): void
    {
        abort_unless(self::canViewAny(), 403);
        \Illuminate\Support\Facades\DB::transaction(function () use ($record, $changes): void {
            $invoice = self::getEloquentQuery()->whereNull('invoices.voided_at')->lockForUpdate()->findOrFail($record->id);
            $invoice->forceFill($changes)->save();
            \Illuminate\Support\Facades\DB::table('audit_logs')->insert([
                'brand_id' => $invoice->brand_id, 'staff_user_id' => Filament::auth()->id(), 'subject_public_id' => $invoice->order->public_id,
                'action' => isset($changes['voided_at']) ? 'invoice.voided' : 'invoice.billing-updated', 'created_at' => now(),
            ]);
        });
    }

    public static function getPages(): array
    {
        return ['index' => ListInvoices::route('/')];
    }
}
