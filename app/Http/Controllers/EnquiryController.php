<?php

namespace App\Http\Controllers;

use App\Support\JsonStore;
use Illuminate\Http\Request;

class EnquiryController extends Controller
{
    public function index()
    {
        return view('enquiry.index');
    }

    public function post(Request $request)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'message' => ['required', 'string', 'max:5000'],
        ]);

        $enquiry = [
            'name' => $request->input('name'),
            'email' => $request->input('email'),
            'message' => $request->input('message'),
            'date' => now()->format('Y-m-d H:i:s'),
        ];

        $path = JsonStore::privatePath('enquiry.json');
        $json = JsonStore::read($path);
        $json[] = $enquiry;
        JsonStore::write($path, $json);

        return response()->json($enquiry);
    }
}
