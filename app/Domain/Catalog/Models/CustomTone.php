<?php

namespace App\Domain\Catalog\Models;

use App\Models\User;
use Database\Factories\CustomToneFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A user's own tone, private to that user. The owner is set through the relation. */
#[UseFactory(CustomToneFactory::class)]
class CustomTone extends Model
{
    /** @use HasFactory<CustomToneFactory> */
    use HasFactory;

    protected $fillable = ['name', 'description', 'sample_content'];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
