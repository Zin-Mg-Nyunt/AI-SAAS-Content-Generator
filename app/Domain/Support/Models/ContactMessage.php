<?php

namespace App\Domain\Support\Models;

use App\Domain\Support\Enums\ContactMessageStatus;
use Database\Factories\ContactMessageFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A message sent through the landing page contact form (HLD A4 section 8, B5.6). It has no user
 * id: a guest and a signed-in user are stored the same way. The visitor's IP is kept only as a
 * keyed hash.
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $subject
 * @property string $message
 * @property ContactMessageStatus $status
 * @property Carbon|null $created_at
 */
#[UseFactory(ContactMessageFactory::class)]
class ContactMessage extends Model
{
    /** @use HasFactory<ContactMessageFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = ['name', 'email', 'subject', 'message', 'status', 'ip_hash'];

    protected $attributes = ['status' => 'new'];

    protected function casts(): array
    {
        return ['status' => ContactMessageStatus::class];
    }
}
