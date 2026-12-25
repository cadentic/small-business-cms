<?php

namespace App\Http\Controllers;

use App\Access\Accounts;
use App\Security\EmailCode;
use App\Services\Msg91;
use App\Support\Agreement;
use App\Support\JsonStore;
use App\Support\Legal;
use App\Support\Notify;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\ImageManager;

class IndexController extends Controller
{
    /** Employee registration. */
    public function postLoginOne(Request $request)
    {
        return $this->register($request, 'employeeregistration', 'employee');
    }

    /** Business registration. */
    public function postLoginThree(Request $request)
    {
        return $this->register($request, 'businessregistration', 'business', [
            'businessName' => $request->input('businessName'),
            'cinNumber' => $request->input('cinNumber'),
            'taxNumber' => $request->input('taxNumber'),
        ]);
    }

    private function register(Request $request, string $folder, string $role, array $extra = [])
    {
        $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'max:255'],
            'firstName' => ['required', 'string', 'max:100'],
            'lastName' => ['nullable', 'string', 'max:100'],
            'mobile' => ['required', 'string', 'max:20'],
            'signature' => ['required', 'string', 'regex:#^data:image/(png|jpeg);base64,#'],
            'agree' => ['accepted'],
            'agreement_version' => ['required', 'string'],
        ], ['agree.accepted' => 'Read the agreement and tick that you accept it.']);

        // They must have accepted the text that is current now, not an older one.
        if (! hash_equals(Agreement::version(), (string) $request->input('agreement_version'))) {
            return response()->json(['message' => 'The agreement changed while you were signing up. Please read it again.', 'agreement_version' => Agreement::version()], 409);
        }

        $this->ensureVerified($request);

        $path = JsonStore::privatePath("{$folder}/user.json");

        // One account per email, whether staff, employee or business.
        if (Accounts::emailTaken((string) $request->input('email'))) {
            return response()->json(['message' => 'This email is already registered.'], 422);
        }

        $user = JsonStore::append($path, [
            'name' => trim($request->input('firstName').' '.$request->input('lastName')),
            'email' => $request->input('email'),
            'password' => Hash::make($request->input('password')),
            'mobile' => $request->input('mobile'),
            'country' => $request->input('country'),
            'street' => $request->input('street'),
            'city' => $request->input('city'),
            'pin' => $request->input('pin'),
        ] + $extra + [
            'role' => $role,
            'date' => now()->format('Y-m-d H:i:s'),
            'validated' => false,
            // What they accepted, when and from where, in case the agreement is ever disputed.
            'acceptance' => [
                'version' => Agreement::version(),
                // The site's terms and privacy policy shown at sign-up, when published.
                'terms_version' => Legal::publishedVersion('terms'),
                'privacy_version' => Legal::publishedVersion('privacy'),
                'accepted_at' => now()->toIso8601String(),
                'ip' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 300),
            ],
        ]);
        $id = (int) $user['id'];

        $signature = JsonStore::privatePath("{$folder}/signatures/{$id}.png");
        File::ensureDirectoryExists(dirname($signature));
        // Decodes only a data URI (never a path or URL) and re-encodes it as a clean PNG.
        ImageManager::usingDriver(GdDriver::class)->decodeDataUri($request->input('signature'))->save($signature);

        // The project form that follows belongs to this account.
        $request->session()->put("registered.{$folder}", $id);

        Notify::staff('registrations.approve', 'New '.($role === 'business' ? 'business' : 'employee').' sign-up: '.$user['name'], [
            "{$user['name']} <{$user['email']}> signed up and is waiting for approval.",
        ], Notify::url('/builder/registrations'), 'Review sign-ups');

        unset($user['password']);

        return response()->json($user);
    }

    /**
     * New accounts need the email (and, when MSG91 is set up, the mobile)
     * that was verified by OTP earlier in this same session.
     */
    private function ensureVerified(Request $request): void
    {
        $session = $request->session();

        if (! EmailCode::isVerified($request, (string) $request->input('email'))) {
            abort(422, 'Please verify your email first.');
        }

        if (app(Msg91::class)->configured()
            && (string) $session->get('verified_mobile') !== (string) $request->input('mobile')) {
            abort(422, 'Please verify your mobile number first.');
        }
    }

    /** Business project details, followed by the agreement PDF. */
    public function postLoginTwo(Request $request)
    {
        $id = $this->projectOwner($request, 'businessregistration');

        return response()->json($this->saveProject($request, 'businessregistration', $id));
    }

    /** Employee project details. */
    public function postLoginFour(Request $request)
    {
        $id = $this->projectOwner($request, 'employeeregistration');

        return response()->json($this->saveProject($request, 'employeeregistration', $id));
    }

    /**
     * The account a project form belongs to: the one registered earlier in this session,
     * or the signed-in account of the same kind.
     */
    private function projectOwner(Request $request, string $folder): int
    {
        $session = $request->session();
        $id = $session->get("registered.{$folder}") ?? ($session->get('folder') === $folder ? $session->get('id') : null);

        abort_if($id === null, 403, 'Register or sign in before adding project details.');

        return (int) $id;
    }

    /** Adds the account's project, or replaces it when it already has one. */
    private function saveProject(Request $request, string $folder, int $id): array
    {
        $project = $this->projectFromRequest($request, $id);

        JsonStore::update(JsonStore::privatePath("{$folder}/project.json"), function (array $list) use ($id, $project) {
            $list = array_values(array_filter($list, fn ($p) => (int) ($p['id'] ?? 0) !== $id));
            $list[] = $project;

            return $list;
        });

        return $project;
    }

    private function projectFromRequest(Request $request, int $id): array
    {
        return [
            'id' => $id,
            'name' => $request->input('name'),
            'description' => $request->input('description'),
            'currency' => $request->input('currency'),
            'minimumBudget' => $request->input('minimumBudget'),
            'maximumBudget' => $request->input('maximumBudget'),
            'pricePerHour' => $request->input('pricePerHour'),
            'date' => now()->format('Y-m-d H:i:s'),
        ];
    }

    public function sendOtp(Request $request, Msg91 $msg91)
    {
        $request->validate(['mobile' => ['required', 'regex:/^[0-9]{6,15}$/']]);

        $otp = (string) random_int(1000, 9999);
        $msg91->sendOtp($request->input('mobile'), $otp, 'Your otp for phone verification is '.$otp);

        return 'sent otp';
    }

    public function validateOtp(Request $request, Msg91 $msg91)
    {
        $request->validate([
            'mobile' => ['required', 'regex:/^[0-9]{6,15}$/'],
            'otp' => ['required', 'digits_between:4,8'],
        ]);

        if ($msg91->verifyOtp($request->input('mobile'), (string) $request->input('otp'))) {
            $request->session()->put('verified_mobile', $request->input('mobile'));

            return response()->json(['validated' => true]);
        }

        return 'false';
    }

    public function login(Request $request)
    {
        $request->validate([
            'email' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        // Five wrong passwords for one address lock it for fifteen minutes, from any address.
        $lock = 'login:'.hash('sha256', strtolower(trim((string) $request->input('email'))));
        if (RateLimiter::tooManyAttempts($lock, 5)) {
            Log::warning('Sign-in locked after repeated failures.', ['ip' => $request->ip()]);

            return response()->json(['message' => 'Too many wrong passwords. Try again in '.ceil(RateLimiter::availableIn($lock) / 60).' minutes, or raise a ticket.'], 429);
        }

        $found = Accounts::byEmail((string) $request->input('email'));

        // Hash even when there is no such account, so timing doesn't show which emails exist.
        $hash = (string) ($found['record']['password'] ?? '$2y$12$AeT2KJr729DMgEw3PzoEs.whgvTqLWgQKq3/OkryAvOA9iuPk72tm');
        if (! Hash::check((string) $request->input('password'), $hash) || ! $found) {
            RateLimiter::hit($lock, 900);
            Log::notice('Failed sign-in.', ['ip' => $request->ip(), 'known_account' => (bool) $found]);

            return response()->json(['message' => 'Wrong email or password.'], 422);
        }

        RateLimiter::clear($lock);

        $account = $found['account'];

        if ($account['status'] === 'declined') {
            return response()->json(['message' => 'Your registration was not approved.'], 403);
        }
        if ($account['status'] !== 'approved') {
            return response()->json(['message' => 'Your account has not been approved yet.'], 403);
        }

        Log::info('Signed in.', ['account' => $account['ref'], 'ip' => $request->ip()]);

        $this->startSession($request, [
            'account_ref' => $account['ref'],
            // Kept for screens that only need the kind of account.
            'role' => $account['kind'] === 'staff' ? 'admin' : $account['kind'],
            'name' => $account['name'],
            'email' => $account['email'],
            'id' => $account['id'],
            'folder' => Accounts::FOLDERS[$account['kind']] ?? null,
            'mobile' => $found['record']['mobile'] ?? null,
        ]);

        return match ($account['kind']) {
            'staff' => 'admin',
            'business' => 'business',
            default => 'employee',
        };
    }

    private function startSession(Request $request, array $values): void
    {
        $request->session()->regenerate();
        $request->session()->put($values);
    }

    public function logout(Request $request)
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    /** The signed-in employee or business account, for its dashboard (no password). */
    public function account(Request $request)
    {
        $folder = $request->session()->get('folder');
        $id = $request->session()->get('id');

        if (! in_array($folder, ['employeeregistration', 'businessregistration'], true)) {
            return response()->json([
                'role' => $request->session()->get('role'),
                'name' => $request->session()->get('name'),
                'email' => $request->session()->get('email'),
            ]);
        }

        $user = collect(JsonStore::read(JsonStore::privatePath("{$folder}/user.json")))->firstWhere('id', $id);
        $project = collect(JsonStore::read(JsonStore::privatePath("{$folder}/project.json")))->firstWhere('id', $id);

        abort_if(! $user, 404);

        $user = collect((array) $user)->except(['password', 'signature'])->all();

        return response()->json([
            'role' => $request->session()->get('role'),
            'kind' => $folder === 'employeeregistration' ? 'employee' : 'business',
            'account' => $user,
            'project' => $project ? collect((array) $project)->except(['password'])->all() : null,
        ]);
    }

    public function agreement()
    {
        return response()->json(Agreement::forScreen());
    }
}
