<?php

namespace App\Http\Controllers\Builder;

use App\Access\Access;
use App\Access\Accounts;
use App\Http\Controllers\Controller;
use App\Support\Agreement;
use App\Support\JsonStore;
use App\Support\Notify;
use Illuminate\Http\Request;

/** Sign-ups waiting for approval: look, approve or decline (with a reason), and the applicant is told. */
class RegistrationController extends Controller
{
    public function show(string $kind, int $id)
    {
        $account = $this->account($kind, $id);
        $project = collect(JsonStore::readArray(JsonStore::privatePath(Accounts::FOLDERS[$kind].'/project.json')))->firstWhere('id', $id);

        return response()->json(['account' => $account, 'project' => $project]);
    }

    public function approve(string $kind, int $id)
    {
        $account = $this->account($kind, $id);
        abort_if($account['status'] === 'approved', 422, 'Already approved.');
        $by = Access::account()['email'] ?? null;

        Accounts::change($kind, (string) $id, fn ($r) => ['validated' => true, 'declined' => false, 'decided_at' => now()->toIso8601String(), 'decided_by' => $by] + $r);

        $attach = null;
        if ($kind === 'business') {
            $project = collect(JsonStore::readArray(JsonStore::privatePath('businessregistration/project.json')))->firstWhere('id', $id);
            $attach = Agreement::pdf(Accounts::find("business:{$id}"), $project);
        }

        Notify::person($account['email'], 'Your account is approved', array_filter([
            "Hello {$account['name']},",
            'Your registration has been approved. You can sign in now.',
            $attach ? 'Your signed agreement is attached.' : null,
        ]), Notify::url('/login'), 'Sign in', $attach, $attach ? 'agreement.pdf' : null);

        return response()->json(Accounts::find("{$kind}:{$id}"));
    }

    public function decline(Request $request, string $kind, int $id)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $account = $this->account($kind, $id);
        $by = Access::account()['email'] ?? null;

        Accounts::change($kind, (string) $id, fn ($r) => ['validated' => false, 'declined' => true, 'decline_reason' => $data['reason'], 'decided_at' => now()->toIso8601String(), 'decided_by' => $by] + $r);

        Notify::person($account['email'], 'About your registration', [
            "Hello {$account['name']},",
            'We are sorry, but we could not approve your registration.',
            'Reason: '.$data['reason'],
        ]);

        return response()->json(Accounts::find("{$kind}:{$id}"));
    }

    private function account(string $kind, int $id): array
    {
        abort_unless(isset(Accounts::FOLDERS[$kind]), 404);
        $account = Accounts::find("{$kind}:{$id}");
        abort_unless($account, 404);

        return $account;
    }
}
