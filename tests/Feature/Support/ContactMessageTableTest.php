<?php

use App\Domain\Support\Enums\ContactMessageStatus;
use App\Domain\Support\Models\ContactMessage;
use Illuminate\Support\Facades\Schema;

it('has the columns from the HLD and no user link', function () {
    expect(Schema::getColumnListing('contact_messages'))
        ->toEqualCanonicalizing(['id', 'name', 'email', 'subject', 'message', 'status', 'ip_hash', 'created_at']);
});

it('defaults a new message to the New status', function () {
    $message = ContactMessage::create([
        'name' => 'Visitor',
        'email' => 'visitor@example.com',
        'subject' => 'Hello',
        'message' => 'A question about credits.',
        'ip_hash' => str_repeat('a', 64),
    ])->refresh();

    expect($message->status)->toBe(ContactMessageStatus::New)
        ->and($message->created_at)->not->toBeNull();
});

it('creates read messages from the factory', function () {
    expect(ContactMessage::factory()->read()->create()->status)->toBe(ContactMessageStatus::Read);
});

it('is indexed by status and date', function () {
    $indexes = collect(Schema::getIndexes('contact_messages'))->pluck('columns');

    expect($indexes->contains(['status', 'created_at']))->toBeTrue();
});
