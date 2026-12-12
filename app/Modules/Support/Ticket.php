<?php

namespace App\Modules\Support;

use Illuminate\Database\Eloquent\Model;

class Ticket extends Model
{
    public const STATUSES = ['open' => 'Awaiting support', 'answered' => 'Awaiting member', 'closed' => 'Closed'];

    public function messages(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(TicketMessage::class)->orderBy('id');
    }

    public function preserveLegacyReply(): void
    {
        if (filled($this->reply) && ! $this->messages()->exists()) {
            $this->messages()->create(['sender' => 'support', 'body' => $this->reply, 'created_at' => $this->updated_at]);
        }
    }
    public function recordCustomerReply(string $body): void
    {
        abort_if($this->status === 'closed', 409, 'This conversation is closed. Start a new support request.');
        $this->preserveLegacyReply();
        $this->messages()->create(['sender' => 'member', 'body' => $body]);
        $this->forceFill(['status' => 'open', 'updated_at' => now()])->save();
    }

    protected $table = 'support_tickets';

    protected $fillable = ['public_id', 'brand_id', 'user_id', 'guest_session_hash', 'topic', 'subject', 'body', 'reply', 'status', 'staff_user_id'];

    protected $hidden = ['id', 'brand_id', 'user_id', 'guest_session_hash', 'staff_user_id'];

    protected $attributes = ['status' => 'open'];

    protected function casts(): array
    {
        return ['subject' => 'encrypted', 'body' => 'encrypted', 'reply' => 'encrypted'];
    }
}
