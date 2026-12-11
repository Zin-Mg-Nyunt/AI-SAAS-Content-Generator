<?php

return [

    /*
     * Limits of the editor's Save (D-049). Starting values: well above what one generation can
     * produce (16,384 output tokens), low enough that parsing stays around a second at worst.
     */
    'max_html_bytes' => 512 * 1024,
    'max_html_tags' => 20_000,

    // Saves per user per minute.
    'saves_per_minute' => 30,

];
