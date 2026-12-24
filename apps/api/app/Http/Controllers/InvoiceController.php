<?php

namespace App\Http\Controllers;

use App\Support\JsonStore;
use Illuminate\Http\Request;

class InvoiceController extends Controller
{
    public function invoiceCreate(Request $request)
    {
        $request->validate(['data' => ['required', 'array']]);

        $path = JsonStore::privatePath('invoice.json');
        $json = JsonStore::read($path);
        $json[] = $request->input('data');
        JsonStore::write($path, $json);

        return response()->json($request->input('data'));
    }

    public function create()
    {
        return view('invoice.create');
    }

    public function showAll()
    {
        return view('invoice.all');
    }
}
