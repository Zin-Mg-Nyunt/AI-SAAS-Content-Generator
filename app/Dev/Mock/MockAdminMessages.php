<?php

namespace App\Dev\Mock;

use Illuminate\Http\Request;

/**
 * Contact Messages preview (shape: AdminMessagesPageProps in
 * resources/js/types/pages/admin.ts): status filter, search on name, email or
 * subject, newest first, 20 per page. `?state=empty` previews no messages,
 * `?message={id}` opens that message (a link from the Dashboard widget).
 * Preview-only.
 */
final class MockAdminMessages
{
    public const int PER_PAGE = 20;

    /**
     * The handcrafted messages plus older ones for paging; three are New.
     * Times are shifted so the newest arrived a few minutes ago.
     *
     * @return list<array<string, mixed>>
     */
    public static function all(): array
    {
        $messages = MockAdmin::contactMessages();
        $topics = ['Pricing question', 'Template idea', 'Login help', 'Partnership', 'Burmese tone request'];
        $people = ['Hnin Wai', 'Ko Thant', 'Sandar', 'Zaw Lin', 'Daw Khin Lay'];

        for ($i = 0; $i < 22; $i++) {
            $name = $people[$i % 5];
            $messages[] = [
                'id' => 200 - $i,
                'name' => $name,
                'email' => strtolower(str_replace(' ', '.', $name)).'@example.com',
                'subject' => $topics[$i % 5],
                'message' => "Hello, I have a question about {$topics[$i % 5]}. Could you tell me more when you have time? Thank you.",
                'status' => 'read',
                'created_at' => gmdate('Y-m-d\TH:i:s\Z', strtotime('2026-11-10T08:00:00Z') - $i * 86_400),
            ];
        }

        return MockClock::shift($messages, ['created_at']);
    }

    /**
     * @return array<string, mixed>
     */
    public static function props(Request $request): array
    {
        $all = $request->query('state') === 'empty' ? [] : self::all();
        $status = in_array($request->query('status'), ['new', 'read'], true) ? (string) $request->query('status') : null;
        $search = is_string($request->query('q')) && trim((string) $request->query('q')) !== '' ? trim((string) $request->query('q')) : null;

        $searched = array_values(array_filter($all, fn (array $message): bool => $search === null
            || str_contains(mb_strtolower($message['name'].' '.$message['email'].' '.$message['subject']), mb_strtolower($search))));
        $matching = array_values(array_filter($searched, fn (array $message): bool => $status === null || $message['status'] === $status));

        return [
            'messages' => MockPaginator::paginate($matching, $request, self::PER_PAGE),
            'filters' => ['status' => $status, 'q' => $search],
            'counts' => [
                'all' => count($all),
                'new' => count(array_filter($all, fn (array $message): bool => $message['status'] === 'new')),
            ],
            'openMessage' => collect($all)->firstWhere('id', (int) $request->query('message', '0')),
        ];
    }
}
