<?php

/*
 * Production isolation rules (D-012): App\Dev is reserved for preview-only code and
 * Tests\ for test-only code; production code must reference neither.
 */

arch('preview-only code is used only by other preview-only code')
    ->expect('App\Dev')
    ->toOnlyBeUsedIn('App\Dev');

arch('production code does not use test code')
    ->expect('App')
    ->not->toUse('Tests');
