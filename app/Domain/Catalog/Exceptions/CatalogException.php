<?php

namespace App\Domain\Catalog\Exceptions;

use RuntimeException;

/** A catalog change the rules refuse (HLD B5.1); the message is shown as is. */
class CatalogException extends RuntimeException
{
    public static function categoryInUse(int $templates): self
    {
        return new self("This category still has {$templates} ".($templates === 1 ? 'template' : 'templates').'. Move or delete them first.');
    }

    public static function listChanged(): self
    {
        return new self('The list changed since you opened it. Reload the page and try again.');
    }
}
