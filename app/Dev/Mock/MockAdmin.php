<?php

namespace App\Dev\Mock;

/**
 * Mock admin data (shapes: resources/js/types/admin.ts and AdminGenerationMeta in
 * generation.ts). Nothing here contains prompts or generated text (HLD G-9). Preview-only.
 */
final class MockAdmin
{
    /**
     * User Management rows, newest first (AdminUserRow[]).
     *
     * @return list<array<string, mixed>>
     */
    public static function users(): array
    {
        $named = [
            [1, 'Kyaw Min', 'kyaw.min@example.com', 'admin', 'active', null, 112, '2026-09-01T03:00:00Z'],
            [2, 'Su Su Hlaing', 'susu.hlaing@example.com', 'admin', 'active', null, 40, '2026-09-03T05:20:00Z'],
            [101, 'Thiri Aung', 'thiri.aung@example.com', 'user', 'active', null, 37, '2026-10-12T09:30:00Z'],
            [102, 'Htet Naing', 'htet@shwecafe.com', 'user', 'suspended', gmdate('Y-m-d\TH:i:s\Z', now()->getTimestamp() + 5 * 86_400), 112, '2026-09-03T11:00:00Z'],
            [103, 'May Su', 'maysu.writes@example.com', 'user', 'unverified', null, 0, '2026-11-21T08:12:00Z'],
            [104, 'Nandar Win', 'nandar.win@example.com', 'user', 'active', null, 268, '2026-10-02T04:45:00Z'],
            [105, 'Aung Ko Ko', 'aungkoko@goldenland.co', 'user', 'active', null, 391, '2026-10-05T07:10:00Z'],
            [106, 'Ei Mon', 'eimon.design@example.com', 'user', 'active', null, 54, '2026-10-09T12:30:00Z'],
            [107, 'Zaw Lin Htut', 'zawlin@example.com', 'user', 'suspended', null, 0, '2026-10-11T02:05:00Z'],
            [109, 'Hnin Wai', 'hninwai@example.com', 'user', 'unverified', null, 0, '2026-11-23T16:40:00Z'],
        ];

        $firstNames = ['Aye', 'Myo', 'Phyo', 'Khin', 'Win', 'Thandar', 'Soe', 'Yadanar', 'Min', 'Chaw'];
        $lastNames = ['Chan', 'Thu', 'Zin', 'Lwin', 'Oo', 'Kyaw', 'Moe', 'Htay'];

        /** Per named user: sign-in methods, 2FA, generations. */
        $extra = [
            1 => [['password'], true, 31], 2 => [['google'], true, 6], 101 => [['password', 'google'], false, 48],
            102 => [['password'], false, 203], 103 => [['password'], false, 0], 104 => [['password'], false, 77],
            105 => [['google'], false, 89], 106 => [['password'], false, 22], 107 => [['password'], false, 17],
            109 => [['google'], false, 0],
        ];

        $rows = array_map(fn (array $row): array => self::userRow(...$row, ...$extra[$row[0]]), $named);

        for ($i = 0; $i < 20; $i++) {
            $name = $firstNames[$i % 10].' '.$lastNames[$i % 8];
            $rows[] = self::userRow(
                id: 120 + $i,
                name: $name,
                email: strtolower(str_replace(' ', '.', $name)).($i + 1).'@example.com',
                role: 'user',
                status: $i % 7 === 3 ? 'unverified' : 'active',
                suspendedUntil: null,
                availableCredits: $i % 7 === 3 ? 0 : (($i * 13) % 90) + 3,
                createdAt: sprintf('2026-11-%02dT%02d:15:00Z', 1 + ($i % 20), 6 + ($i % 12)),
                signInMethods: $i % 3 === 0 ? ['google'] : ['password'],
                twoFactor: false,
                generations: $i % 7 === 3 ? 0 : ($i * 7) % 60,
            );
        }

        usort($rows, fn (array $a, array $b): int => strcmp($b['created_at'], $a['created_at']));

        return $rows;
    }

    /**
     * Suspension history for one user (Suspension[]).
     *
     * @return list<array<string, mixed>>
     */
    public static function suspensions(int $userId): array
    {
        if ($userId !== 102) {
            return [];
        }

        return [
            ['id' => 31, 'type' => 'temporary', 'starts_at' => '2026-11-22T10:00:00Z', 'ends_at' => '2026-11-29T10:00:00Z', 'reason' => 'Repeated scripted generation requests from several IPs.', 'admin_name' => 'Kyaw Min', 'ended_at' => null, 'end_reason' => null],
            ['id' => 18, 'type' => 'temporary', 'starts_at' => '2026-10-10T08:00:00Z', 'ends_at' => '2026-10-11T08:00:00Z', 'reason' => 'Spam content reported by a customer.', 'admin_name' => 'Su Su Hlaing', 'ended_at' => '2026-10-11T08:00:00Z', 'end_reason' => 'Expired'],
        ];
    }

    /**
     * Account Activity for one user, newest first (LoginEvent[]).
     *
     * @return list<array<string, mixed>>
     */
    public static function loginEvents(): array
    {
        $events = [
            ['login', '2026-11-24T09:02:00Z'], ['logout', '2026-11-23T18:40:00Z'], ['google', '2026-11-23T08:15:00Z'],
            ['failed', '2026-11-22T21:03:00Z'], ['failed', '2026-11-22T21:02:00Z'], ['login', '2026-11-20T07:55:00Z'],
            ['logout', '2026-11-18T19:10:00Z'], ['login', '2026-11-18T09:00:00Z'],
        ];

        return array_map(fn (array $event, int $index): array => [
            'id' => 7000 - $index,
            'type' => $event[0],
            'ip' => $index % 3 === 0 ? '103.25.12.'.(40 + $index) : '37.111.4.'.(10 + $index),
            'user_agent' => $index % 2 === 0 ? 'Chrome 131 on Windows' : 'Safari on iPhone',
            'created_at' => $event[1],
        ], $events, array_keys($events));
    }

    /**
     * A user's generations as admins see them: metadata only (AdminGenerationMeta[]).
     *
     * @return list<array<string, mixed>>
     */
    public static function generationMeta(): array
    {
        $rows = [
            ['Facebook Post', 'Shwe Café voice', 'en', 'completed', 412, 286, null],
            ['Blog Article Writer', 'Friendly Expert', 'en', 'completed', 398, 1440, null],
            ['Instagram Caption', 'Casual', 'en', 'incomplete', 380, 8192, null],
            ['Company Announcement', 'Formal Burmese', 'my', 'completed', 455, 903, null],
            ['Promotional Email', 'Persuasive', 'en', 'failed', 402, null, 'timeout'],
            ['Product Description', 'Professional', 'en', 'completed', 377, 512, null],
            ['Facebook Ad Copy', 'Persuasive', 'my', 'failed', 0, null, 'blocked'],
            ['Welcome Email', 'Friendly Expert', 'en', 'cancelled', null, null, null],
            ['Google Ads Headlines', 'Gen Z hype', 'en', 'expired', null, null, 'rate_limit'],
        ];

        return array_map(fn (array $row, int $index): array => [
            'id' => '01JDGEN'.str_pad((string) (90 - $index), 19, '0', STR_PAD_LEFT),
            'content_id' => $row[3] === 'completed' ? '01JDCONTENT'.str_pad((string) $index, 15, '0', STR_PAD_LEFT) : null,
            'template_name' => $row[0],
            'tone_name' => $row[1],
            'language' => $row[2],
            'status' => $row[3],
            'model_id' => in_array($row[3], ['cancelled', 'expired'], true) ? null : 'gemini-2.5-flash',
            'input_tokens' => $row[4],
            'output_tokens' => $row[5],
            'error_class' => $row[6],
            'created_at' => sprintf('2026-11-%02dT08:%02d:00Z', 24 - $index * 2, 10 + $index),
            'completed_at' => in_array($row[3], ['completed', 'incomplete', 'failed'], true) ? sprintf('2026-11-%02dT08:%02d:18Z', 24 - $index * 2, 10 + $index) : null,
        ], $rows, array_keys($rows));
    }

    /**
     * Admin Activity Logs, newest first, secrets redacted (ActivityLog[]).
     *
     * @return list<array<string, mixed>>
     */
    public static function activityLogs(): array
    {
        $logs = [
            ['Kyaw Min', 'user.suspended', 'user', 102, 'Htet Naing (#102)', ['status' => 'active'], ['status' => 'suspended', 'until' => '2026-11-29', 'reason' => 'Repeated scripted generation requests from several IPs.'], '2026-11-22T10:00:00Z'],
            ['Su Su Hlaing', 'credits.adjusted', 'user', 104, 'Nandar Win (#104)', ['balance' => 263], ['balance' => 268, 'amount' => 5, 'reason' => 'Compensation: duplicate failures on 14 Nov'], '2026-11-20T06:30:00Z'],
            ['Kyaw Min', 'template.updated', 'template', 6, 'Template #6 Blog Article Writer', ['sort_order' => 6], ['sort_order' => 5], '2026-11-19T04:10:00Z'],
            ['Kyaw Min', 'settings.updated', 'settings', 'credits', 'Settings · Credits', ['signup_bonus' => 25], ['signup_bonus' => 20], '2026-11-18T09:45:00Z'],
            ['Su Su Hlaing', 'provider.updated', 'ai_provider', 1, 'AI provider #1 Google Gemini', ['api_key' => '[redacted]'], ['api_key' => '[redacted]'], '2026-11-16T02:20:00Z'],
            ['Kyaw Min', 'tone.deactivated', 'system_tone', 6, 'System tone #6 Festive', ['is_active' => true], ['is_active' => false], '2026-10-28T09:00:00Z'],
            ['Kyaw Min', 'package.created', 'credit_package', 4, 'Package #4 Agency', null, ['name' => 'Agency', 'credits' => 1000, 'price_cents' => 3999], '2026-10-26T03:00:00Z'],
            ['Su Su Hlaing', 'user.deleted', 'user', 108, 'Deleted user #108', ['status' => 'active', 'balance' => 12], ['status' => 'deleted', 'forfeited' => 12, 'reason' => 'Requested by the account owner by email'], '2026-10-24T11:15:00Z'],
            ['Kyaw Min', 'maintenance.enabled', 'settings', 'maintenance', 'Settings · Maintenance', ['enabled' => false], ['enabled' => true, 'message' => 'Upgrading the server. Back in 30 minutes.'], '2026-10-20T15:00:00Z'],
            ['Kyaw Min', 'maintenance.disabled', 'settings', 'maintenance', 'Settings · Maintenance', ['enabled' => true], ['enabled' => false], '2026-10-20T15:32:00Z'],
            ['Su Su Hlaing', 'category.created', 'template_category', 7, 'Category #7 Seasonal', null, ['name' => 'Seasonal', 'is_active' => false], '2026-10-15T08:00:00Z'],
            ['Kyaw Min', 'user.unsuspended', 'user', 102, 'Htet Naing (#102)', ['status' => 'suspended'], ['status' => 'active', 'reason' => 'Reviewed: report was a misunderstanding'], '2026-10-11T08:00:00Z'],
        ];

        usort($logs, fn (array $a, array $b): int => strcmp($b[7], $a[7]));

        return array_map(fn (array $log, int $index): array => [
            'id' => 400 - $index,
            'admin_name' => $log[0],
            'action' => $log[1],
            'target_type' => $log[2],
            'target_id' => $log[3],
            'target_label' => $log[4],
            'before' => $log[5],
            'after' => $log[6],
            'ip' => '103.25.12.'.(20 + $index),
            'created_at' => $log[7],
        ], $logs, array_keys($logs));
    }

    /**
     * System Errors tab: grouped, redacted (ErrorLogGroup[]).
     *
     * @return list<array<string, mixed>>
     */
    public static function errorGroups(): array
    {
        return [
            ['id' => 61, 'level' => 'critical', 'category' => 'payment', 'message' => 'Payment received for a deleted account', 'first_seen' => '2026-11-21T05:30:10Z', 'last_seen' => '2026-11-21T05:30:10Z', 'count' => 1, 'alert_sent' => true, 'context' => ['payment_id' => 947, 'stripe_session_id' => 'cs_test_a1C4E19B2F7A'.'…', 'route' => 'POST /stripe/webhook']],
            ['id' => 60, 'level' => 'error', 'category' => 'provider', 'message' => 'Gemini first-token timeout', 'first_seen' => '2026-11-14T02:11:00Z', 'last_seen' => '2026-11-24T07:42:00Z', 'count' => 14, 'alert_sent' => false, 'context' => ['model' => 'gemini-2.5-flash', 'error_class' => 'timeout', 'generation_id' => '01JDGEN0000000000000000086']],
            ['id' => 59, 'level' => 'warning', 'category' => 'provider', 'message' => 'Gemini rate limit reached (429)', 'first_seen' => '2026-11-10T09:00:00Z', 'last_seen' => '2026-11-23T09:04:00Z', 'count' => 37, 'alert_sent' => false, 'context' => ['model' => 'gemini-2.5-flash', 'http_status' => 429, 'retry_after_s' => 42]],
            ['id' => 58, 'level' => 'warning', 'category' => 'generation', 'message' => 'Generation blocked by provider safety filter', 'first_seen' => '2026-11-06T08:45:00Z', 'last_seen' => '2026-11-12T13:20:00Z', 'count' => 3, 'alert_sent' => false, 'context' => ['finish_reason' => 'SAFETY', 'generation_id' => '01JDGEN0000000000000000084']],
            ['id' => 57, 'level' => 'warning', 'category' => 'auth', 'message' => 'Repeated failed logins for one account', 'first_seen' => '2026-11-22T21:01:00Z', 'last_seen' => '2026-11-22T21:03:00Z', 'count' => 5, 'alert_sent' => false, 'context' => ['user_id' => 101, 'ip' => '37.111.4.13']],
            ['id' => 56, 'level' => 'critical', 'category' => 'app', 'message' => 'SMTP connection refused', 'first_seen' => '2026-11-02T01:00:00Z', 'last_seen' => '2026-11-02T01:48:00Z', 'count' => 9, 'alert_sent' => true, 'context' => ['host' => 'smtp.example.com', 'port' => 587]],
            ['id' => 55, 'level' => 'error', 'category' => 'payment', 'message' => 'Stripe webhook signature verification failed', 'first_seen' => '2026-10-30T04:00:00Z', 'last_seen' => '2026-10-30T04:06:00Z', 'count' => 4, 'alert_sent' => false, 'context' => ['route' => 'POST /stripe/webhook', 'http_status' => 400]],
            ['id' => 54, 'level' => 'info', 'category' => 'app', 'message' => 'Stale generation finalised by watchdog', 'first_seen' => '2026-10-21T06:00:00Z', 'last_seen' => '2026-11-19T03:30:00Z', 'count' => 2, 'alert_sent' => false, 'context' => ['generation_id' => '01JDGEN0000000000000000071']],
        ];
    }

    /**
     * Contact Messages, newest first (ContactMessage[]).
     *
     * @return list<array<string, mixed>>
     */
    public static function contactMessages(): array
    {
        $messages = [
            ['Ko Zaw', 'kozaw@example.com', 'Can I pay with KBZPay?', 'Hello, I would like to buy the Standard package but I do not have a card. Do you accept KBZPay or WavePay? Thank you.', 'new', '2026-11-24T07:30:00Z'],
            ['Moe Thida', 'moethida@example.com', 'Burmese output quality', 'The Burmese captions are great, but sometimes the spelling of brand names changes. Is there a way to keep English brand names?', 'new', '2026-11-23T12:05:00Z'],
            ['Daniel Lee', 'daniel@agency.example', 'Agency plan?', 'We manage social media for 12 clients. Do you plan to offer team accounts or a larger package?', 'new', '2026-11-22T03:44:00Z'],
            ['Su Myat', 'sumyat@example.com', 'Verification email not received', 'I registered yesterday but did not get the verification email. I checked my spam folder too.', 'read', '2026-11-20T09:10:00Z'],
            ['Aung Paing', 'aungpaing@example.com', 'Feature request: more templates', 'Could you add a template for Viber group announcements? Many of my customers use Viber.', 'read', '2026-11-18T14:22:00Z'],
            ['Grace Tan', 'grace.tan@example.com', 'Invoice for my purchase', 'Could you send an invoice for my Business package purchase on 19 November?', 'read', '2026-11-19T15:00:00Z'],
            ['Phyo Wai', 'phyowai@example.com', 'Thank you!', 'Just wanted to say the tool saves me hours every week. Great job.', 'read', '2026-11-15T06:35:00Z'],
            ['Kyi Kyi', 'kyikyi@example.com', 'Account suspended?', 'I cannot log in and it says my account is suspended. Can you tell me why?', 'read', '2026-11-12T10:50:00Z'],
        ];

        usort($messages, fn (array $a, array $b): int => strcmp($b[5], $a[5]));

        return array_map(fn (array $row, int $index): array => [
            'id' => 300 - $index,
            'name' => $row[0],
            'email' => $row[1],
            'subject' => $row[2],
            'message' => $row[3],
            'status' => $row[4],
            'created_at' => $row[5],
        ], $messages, array_keys($messages));
    }

    /**
     * @param  list<string>  $signInMethods
     * @return array<string, mixed>
     */
    private static function userRow(int $id, string $name, string $email, string $role, string $status, ?string $suspendedUntil, int $availableCredits, string $createdAt, array $signInMethods, bool $twoFactor, int $generations): array
    {
        return [
            'id' => $id,
            'name' => $name,
            'email' => $email,
            'role' => $role,
            'status' => $status,
            'suspended_until' => $suspendedUntil,
            'sign_in_methods' => $signInMethods,
            'two_factor_enabled' => $twoFactor,
            'available_credits' => $availableCredits,
            'generations_count' => $generations,
            'created_at' => $createdAt,
        ];
    }
}
