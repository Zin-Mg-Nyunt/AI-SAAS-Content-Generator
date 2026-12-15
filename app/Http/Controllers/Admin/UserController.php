<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\AdminAudit;
use App\Domain\Admin\AdminUserDirectory;
use App\Domain\Billing\CreditLedger;
use App\Domain\Billing\Exceptions\CreditException;
use App\Domain\Identity\Actions\DeleteAccount;
use App\Domain\Identity\Actions\SuspendUser;
use App\Domain\Identity\Actions\UnsuspendUser;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Exceptions\AccountDeletionException;
use App\Domain\Identity\Exceptions\AdminUserActionException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminReasonRequest;
use App\Http\Requests\Admin\CreditAdjustmentRequest;
use App\Http\Requests\Admin\SuspendUserRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin Users and User Detail (HLD A7, B5.3, B5.4). Actions answer JSON: the page updates the
 * row itself. Every change writes the Admin Activity Log; a superadmin is never suspended or
 * deleted (D-039), and a deleted account is not found.
 */
class UserController extends Controller
{
    public function index(Request $request, AdminUserDirectory $directory): Response
    {
        $search = trim((string) $request->query('q', '')) ?: null;
        $status = in_array($request->query('status'), AdminUserDirectory::STATUSES, true) ? (string) $request->query('status') : null;

        return Inertia::render('admin/Users', [
            'filters' => ['q' => $search, 'status' => $status],
            'users' => $directory->paginate($search === null ? null : mb_substr($search, 0, 100), $status),
            'total' => $directory->total(),
        ]);
    }

    public function show(Request $request, User $user, AdminUserDirectory $directory): Response
    {
        $this->ensureNotDeleted($user);

        $date = fn (string $key): ?string => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query($key)) === 1 ? (string) $request->query($key) : null;
        $filters = [
            'tab' => in_array($request->query('tab'), AdminUserDirectory::TABS, true) ? (string) $request->query('tab') : 'overview',
            'status' => is_string($request->query('status')) && $request->query('status') !== '' ? (string) $request->query('status') : null,
            'type' => is_string($request->query('type')) && $request->query('type') !== '' ? (string) $request->query('type') : null,
            'from' => $date('from'),
            'to' => $date('to'),
        ];

        return Inertia::render('admin/UserDetail', [
            'user' => $directory->detail($user),
            'filters' => $filters,
            'generations' => $directory->generations($user, $filters),
            'transactions' => $directory->transactions($user, $filters),
            'activity' => $directory->activity($user),
            'actions' => $directory->actions($user),
        ]);
    }

    public function suspend(SuspendUserRequest $request, User $user, SuspendUser $suspend): JsonResponse
    {
        $this->ensureNotDeleted($user);
        $until = $request->input('until');

        return $this->attempt(function () use ($request, $user, $suspend, $until): string {
            $suspend->handle($user, $until === null ? null : CarbonImmutable::parse((string) $until), $request->reason(), $request->user());

            return $until === null ? 'Account suspended permanently' : 'Account suspended';
        });
    }

    public function unsuspend(AdminReasonRequest $request, User $user, UnsuspendUser $unsuspend): JsonResponse
    {
        $this->ensureNotDeleted($user);

        return $this->attempt(function () use ($request, $user, $unsuspend): string {
            $unsuspend->handle($user, $request->reason(), $request->user());

            return 'Suspension ended';
        });
    }

    public function adjustCredits(CreditAdjustmentRequest $request, User $user, CreditLedger $ledger, AdminAudit $audit): JsonResponse
    {
        $this->ensureNotDeleted($user);
        $amount = $request->integer('amount');

        return $this->attempt(function () use ($request, $user, $ledger, $audit, $amount): string {
            DB::transaction(function () use ($request, $user, $ledger, $audit, $amount): void {
                $entry = $ledger->adjust($user, $amount, $request->user(), $request->reason());

                $audit->record($request->user(), 'user.credits_adjusted', 'user', $user->id,
                    ['balance' => $entry->balance_before],
                    ['balance' => $entry->balance_after, 'amount' => $amount, 'reason' => $request->reason()],
                );
            });

            return $amount > 0 ? "Added {$amount} credits" : 'Deducted '.abs($amount).' credits';
        });
    }

    public function destroy(AdminReasonRequest $request, User $user, DeleteAccount $deleteAccount): JsonResponse
    {
        $this->ensureNotDeleted($user);

        return $this->attempt(function () use ($request, $user, $deleteAccount): string {
            $deleteAccount->handle($user, $request->user(), $request->reason());

            return 'Account deleted';
        });
    }

    /**
     * @param  callable(): string  $action
     */
    private function attempt(callable $action): JsonResponse
    {
        try {
            return response()->json(['message' => $action()]);
        } catch (AdminUserActionException|AccountDeletionException $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        } catch (CreditException $exception) {
            return response()->json(['message' => $exception->getMessage(), 'errors' => ['amount' => [$exception->getMessage()]]], 422);
        }
    }

    private function ensureNotDeleted(User $user): void
    {
        abort_if($user->status === UserStatus::Deleted, 404);
    }
}
