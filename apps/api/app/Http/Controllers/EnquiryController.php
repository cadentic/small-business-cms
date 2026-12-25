<?php

namespace App\Http\Controllers;

use App\Access\Access;
use App\Support\Enquiries;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Enquiries from the enquiry form and the pages' contact forms (see App\Support\Enquiries).
 * The public form is guarded by the public.form middleware (email code, spam checks).
 */
class EnquiryController extends Controller
{
    public const STATUSES = Enquiries::STATUSES;

    public function post(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email:rfc', 'max:255'],
            'message' => ['required', 'string', 'max:5000'],
            'topic' => ['nullable', 'string', 'max:200'],
        ]);

        $enquiry = Enquiries::create($data, $request->attributes->get('sbcms.form_key')['name'] ?? null);

        return response()->json(collect($enquiry)->only(['name', 'email', 'message', 'date']));
    }

    public function index()
    {
        return response()->json(Enquiries::all());
    }

    public function reply(Request $request, string $id)
    {
        $data = $request->validate(['message' => ['required', 'string', 'max:20000']]);

        return response()->json(Enquiries::reply($id, $data['message'], (Access::account()['name'] ?? '') ?: 'Support'));
    }

    public function status(Request $request, string $id)
    {
        $data = $request->validate(['status' => ['required', Rule::in(Enquiries::STATUSES)]]);

        return response()->json(Enquiries::setStatus($id, $data['status']));
    }
}
