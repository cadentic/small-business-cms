<?php

namespace App\Http\Controllers;

use App\Mail\attachmail;
use App\Mail\DemoEmail;
use App\Services\Msg91;
use App\Support\JsonStore;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Intervention\Image\ImageManager;

class IndexController extends Controller
{
    /** Agreement clauses read from public/json/agreement.json into the PDF view. */
    private const AGREEMENT_KEYS = [
        'terminate', 'insurance', 'coverage', 'advance', 'failure', 'fees', 'penalty', 'represent',
        'idemnification', 'confidentiality', 'inspections', 'excuse', 'vendor', 'waiver', 'miscellaneous',
        'severability', 'subcontract', 'definition', 'nondisclosure', 'use', 'permitted', 'return',
        'negotiation', 'term', 'rights', 'future', 'amendments', 'severance', 'law', 'general',
    ];

    public function index()
    {
        return redirect('/client_main/client_main_content');
    }

    public function gotoAdmin()
    {
        return view('admin');
    }

    public function gotoEmployee()
    {
        return view('employee');
    }

    public function gotoLoginOne()
    {
        return view('loginone');
    }

    public function gotoLoginTwo()
    {
        return view('logintwo');
    }

    public function gotoLoginFour()
    {
        return view('loginfour');
    }

    public function gotoLoginThree()
    {
        return view('loginthree');
    }

    public function gotoMain(string $fileName)
    {
        return view('main')->with('fileName', $fileName);
    }

    public function gotoInner(string $fileName)
    {
        return view('inner')->with('fileName', $fileName);
    }

    public function gotoInner2(string $fileName)
    {
        return view('inner2')->with('fileName', $fileName);
    }

    public function gotoInner3(string $fileName)
    {
        return view('inner3')->with('fileName', $fileName);
    }

    public function gotoInner4(string $fileName)
    {
        return view('inner4')->with('fileName', $fileName);
    }

    public function gotoInnerblank(string $fileName)
    {
        return view('innerblank')->with('fileName', $fileName);
    }

    public function gotoInnerblank2(string $fileName)
    {
        return view('innerblank2')->with('fileName', $fileName);
    }

    public function import_menu()
    {
        return response(JsonStore::readRaw(public_path('menu.json')), 200, ['Content-Type' => 'application/json']);
    }

    public function export_menu(Request $request)
    {
        JsonStore::write(public_path('menu.json'), json_encode($request->input('body')));

        // Keep the builder's copy of this menu in step with the old menu builder.
        app(\App\Builder\MenuBuilder::class)->importLegacy('main');

        return response()->json(['saved' => true]);
    }

    public function import_client_main()
    {
        return response(JsonStore::readRaw(public_path('client_main_content.json')), 200, ['Content-Type' => 'application/json']);
    }

    public function addItems()
    {
        return view('admin_products');
    }

    public function invoices()
    {
        return view('invoices');
    }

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
        ]);

        $this->ensureVerified($request);

        $path = JsonStore::privatePath("{$folder}/user.json");
        $json = JsonStore::read($path);

        foreach ($json as $existing) {
            if (strcasecmp($existing->email ?? '', $request->input('email')) === 0) {
                return response()->json(['message' => 'This email is already registered.'], 422);
            }
        }

        $id = JsonStore::nextId($json);

        $user = [
            'id' => $id,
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
        ];

        $json[] = $user;
        JsonStore::write($path, $json);

        $signature = JsonStore::privatePath("{$folder}/signatures/{$id}.png");
        File::ensureDirectoryExists(dirname($signature));
        ImageManager::gd()->read($request->input('signature'))->toPng()->save($signature);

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

        if (strcasecmp((string) $session->get('verified_email'), (string) $request->input('email')) !== 0) {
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
        $path = JsonStore::privatePath('businessregistration/project.json');
        $json = JsonStore::read($path);
        $id = JsonStore::nextId($json);

        $project = $this->projectFromRequest($request, $id);
        $json[] = $project;
        JsonStore::write($path, $json);

        Mail::to(config('cms.business_approver'))->send(new DemoEmail(
            'View: '.url('/businessregistration/show/'.$id).'<br>'.'Approve: '.url('/businessregistration/validate/'.$id)
        ));

        $users = JsonStore::read(JsonStore::privatePath('businessregistration/user.json'));
        $owner = collect($users)->firstWhere('id', $id);

        if ($owner) {
            $agreement = JsonStore::read(JsonStore::publicPath('agreement.json'), new \stdClass);
            $data = ['description' => $project['description']];

            foreach (self::AGREEMENT_KEYS as $key) {
                $data[$key] = $agreement->{$key} ?? '';
            }

            $data['name'] = $owner->name;
            $data['address'] = $owner->street.', '.$owner->city.', '.$owner->country.' - '.$owner->pin;
            $data['sign'] = JsonStore::privatePath("businessregistration/signatures/{$id}.png");

            Pdf::loadView('pdfview', $data)->save(JsonStore::privatePath("businessregistration/{$id}.pdf"));
            Mail::to($owner->email)->send(new attachmail($id));
        }

        return response()->json($project);
    }

    /** Employee project details. */
    public function postLoginFour(Request $request)
    {
        $path = JsonStore::privatePath('employeeregistration/project.json');
        $json = JsonStore::read($path);
        $id = JsonStore::nextId($json);

        $project = $this->projectFromRequest($request, $id);
        $json[] = $project;
        JsonStore::write($path, $json);

        Mail::to(config('cms.employee_approver'))->send(new DemoEmail(
            'View: '.url('/employeeregistration/show/'.$id).'<br>'.'Approve: '.url('/employeeregistration/validate/'.$id)
        ));

        return response()->json($project);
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

    public function validateBusiness(int $id)
    {
        $this->markValidated('businessregistration', $id);

        return 'Business User Validated';
    }

    public function validateEmployee(int $id)
    {
        $this->markValidated('employeeregistration', $id);

        return 'Employee Validated';
    }

    private function markValidated(string $folder, int $id): void
    {
        $path = JsonStore::privatePath("{$folder}/user.json");
        $json = JsonStore::read($path);

        foreach ($json as $obj) {
            if ((int) $obj->id === $id) {
                $obj->validated = true;
            }
        }

        JsonStore::write($path, $json);
    }

    public function showBusiness(int $id)
    {
        return $this->showRegistration('businessregistration', $id);
    }

    public function showEmployee(int $id)
    {
        return $this->showRegistration('employeeregistration', $id);
    }

    private function showRegistration(string $folder, int $id)
    {
        $user = collect(JsonStore::read(JsonStore::privatePath("{$folder}/user.json")))->firstWhere('id', $id);
        $project = collect(JsonStore::read(JsonStore::privatePath("{$folder}/project.json")))->firstWhere('id', $id);

        abort_if(! $user && ! $project, 404);

        $merged = array_merge((array) $user, (array) $project);
        unset($merged['password']);

        return response()->json((object) $merged);
    }

    public function login(Request $request)
    {
        $request->validate([
            'email' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $email = (string) $request->input('email');
        $password = (string) $request->input('password');

        foreach (JsonStore::read(JsonStore::privatePath('admin.json')) as $admin) {
            if (hash_equals((string) $admin->email, $email) && Hash::check($password, (string) $admin->password)) {
                $this->startSession($request, ['role' => $admin->role, 'name' => $admin->name, 'email' => $admin->email]);

                return 'admin';
            }
        }

        $accounts = [
            'employeeregistration' => 'employee',
            'businessregistration' => 'client',
        ];

        foreach ($accounts as $folder => $answer) {
            foreach (JsonStore::read(JsonStore::privatePath("{$folder}/user.json")) as $user) {
                if (strcasecmp((string) $user->email, $email) === 0 && Hash::check($password, (string) $user->password)) {
                    if ($user->validated !== true) {
                        return back()->with('error', 'Your account has not been approved by admin');
                    }

                    $this->startSession($request, [
                        'role' => $user->role,
                        'name' => $user->name,
                        'email' => $user->email,
                        'mobile' => $user->mobile,
                    ]);

                    return $answer;
                }
            }
        }

        return back()->with('error', 'Wrong Credentials');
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

        return redirect('/client_main/client_main_content');
    }
}
