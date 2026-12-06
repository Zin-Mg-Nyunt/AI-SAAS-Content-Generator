<?php

namespace App\Domain\Catalog\Models;

use Database\Factories\SystemToneFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** An admin-managed tone (HLD G-11). */
#[UseFactory(SystemToneFactory::class)]
class SystemTone extends Model
{
    /** @use HasFactory<SystemToneFactory> */
    use HasFactory;

    protected $fillable = ['name', 'description', 'style_instructions', 'sample_content', 'is_active', 'sort_order'];

    /** @var list<string> */
    protected $hidden = ['style_instructions'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }
}
