<?php

namespace App\Http\Controllers;

use App\Support\JsonStore;
use Illuminate\Http\Request;

class AdminController extends Controller
{
    public function getProducts()
    {
        return response()->json(JsonStore::read(JsonStore::privatePath('product.json')));
    }

    public function addProduct(Request $request)
    {
        $request->validate(['name' => ['required', 'string', 'max:255']]);

        $path = JsonStore::privatePath('product.json');
        $json = JsonStore::read($path);
        $json[] = $request->input('name');
        JsonStore::write($path, $json);

        return response()->json($request->input('name'));
    }

    public function getInvoices()
    {
        return response()->json(JsonStore::read(JsonStore::privatePath('invoice.json')));
    }
}
