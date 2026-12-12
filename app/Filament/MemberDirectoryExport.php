<?php

namespace App\Filament;

use App\Models\User;
use App\Modules\Matchmaking\BirthOptions;
use App\Modules\Payment\Order;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Crypt;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MemberDirectoryExport
{
    private const COLUMNS = [
        'SL No', 'Profile ID', 'Name', 'Gender', 'City', 'Profile status', 'Joined (IST)', 'Father Name', 'Mother Name',
        'No. of Sister', 'No. of Brother', 'Education Qualification', 'Occupation', 'Family Background', 'Diet', 'Lifestyle',
        'Rasi', 'Star', 'Date of Birth', 'Time of Birth', 'Package Name', 'Purchase Date', 'Paid Amount', 'Mode of Payment',
        'Payment Ref No', 'Expiry Date',
    ];

    public static function download(Builder $members, StaffUser $staff, array $statuses): BinaryFileResponse
    {
        $options = new Options;
        $options->DEFAULT_ROW_STYLE = (new Style)->setFontName('Calibri')->setFontSize(12)
            ->setCellAlignment('center')->setCellVerticalAlignment('center');
        foreach ([7, 18, 23, 13, 17, 19, 24, 23, 23, 16, 16, 25, 28, 28, 17, 28, 16, 18, 16, 16, 20, 24, 15, 21, 26, 24] as $index => $width) {
            $options->setColumnWidth($width, $index + 1);
        }

        return XlsxDownload::make('member-directory', self::COLUMNS, self::rows($members, $staff, $statuses),
            fn (array $row) => $row, $options, (clone $options->DEFAULT_ROW_STYLE)->setFontBold());
    }

    private static function rows(Builder $members, StaffUser $staff, array $statuses): iterable
    {
        $serial = 0;
        $includeReference = $staff->allows('brand_admin', 'finance');
        foreach ($members->where('users.brand_id', $staff->brand_id)->lazy(500)->chunk(500) as $batch) {
            $orders = Order::query()->where('orders.brand_id', $staff->brand_id)->whereIn('orders.user_id', $batch->pluck('id'))
                ->where('orders.kind', 'membership')->where('orders.status', 'paid')
                ->whereNotExists(fn ($query) => $query->from('orders as newer')->selectRaw('1')
                    ->whereColumn('newer.brand_id', 'orders.brand_id')->whereColumn('newer.user_id', 'orders.user_id')
                    ->where('newer.kind', 'membership')->where('newer.status', 'paid')->whereColumn('newer.id', '>', 'orders.id'))
                ->leftJoin('subscriptions as s', 's.order_id', '=', 'orders.id')->leftJoin('payments as p', 'p.order_id', '=', 'orders.id')
                ->select('orders.*', 's.ends_at as expiry', 'p.upi_app', 'p.payment_mode')
                ->when($includeReference, fn ($query) => $query->selectRaw('COALESCE(p.transaction_number, p.reference) AS payment_reference'))
                ->get()->keyBy('user_id');

            foreach ($batch as $member) {
                yield self::row(++$serial, $member, $orders->get($member->id), $statuses);
            }
        }
    }

    private static function row(int $serial, User $member, ?Order $order, array $statuses): array
    {
        $profile = $member->profile;
        $family = $profile?->answers[4] ?? [];
        $birth = $profile?->answers[5] ?? [];
        $diet = $family['diet'] ?? null;
        $siblings = ['none' => 0, 'one_elder' => '1 elder', 'one_younger' => '1 younger', 'two' => 2, 'three' => 3, 'four_plus' => '4 or more'];

        return [
            $serial, $profile?->profile_code, $profile?->display_name, $profile?->gender ? ucfirst($profile->gender) : null, $profile?->city,
            $statuses[$profile?->status ?? 'none'] ?? $profile?->status, self::date($member->getRawOriginal('created_at')),
            $family['father_name'] ?? null, $family['mother_name'] ?? null,
            $siblings[$family['sisters'] ?? ''] ?? ($family['sisters'] ?? null),
            $siblings[$family['brothers'] ?? ''] ?? ($family['brothers'] ?? null),
            $profile?->education, $profile?->occupation, self::labels($family['family_summary'] ?? null),
            $diet === 'nonvegetarian' ? 'Non-vegetarian' : self::labels($diet), self::labels($family['lifestyle_summary'] ?? null),
            BirthOptions::RASIS[$birth['rasi'] ?? -1] ?? null, BirthOptions::STARS[$birth['nakshatra'] ?? -1] ?? null,
            $profile?->date_of_birth?->format('Y-m-d'), $birth['birth_time'] ?? null,
            $order?->product_name ?? ($profile ? 'Free' : null), self::date($order?->getRawOriginal('paid_at')),
            $order ? $order->amount_minor / 100 : null, $order ? ProfilePurchases::paymentMethod($order) : null,
            self::paymentReference($order?->payment_reference), self::date($order?->expiry),
        ];
    }

    private static function date(?string $value): ?string
    {
        return $value ? CarbonImmutable::parse($value)->timezone('Asia/Kolkata')->format('Y-m-d H:i:s') : null;
    }

    private static function labels(string|array|null $value): ?string
    {
        return $value === null ? null : str_replace('_', ' ', is_array($value) ? implode(', ', $value) : $value);
    }

    private static function paymentReference(?string $encrypted): ?string
    {
        try {
            return $encrypted ? Crypt::decryptString($encrypted) : null;
        } catch (DecryptException) {
            return null;
        }
    }
}
