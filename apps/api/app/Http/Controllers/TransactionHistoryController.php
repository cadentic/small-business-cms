<?php

namespace App\Http\Controllers;

use App\Support\JsonStore;

class TransactionHistoryController extends Controller
{
    public function getHistory()
    {
        return response()->json(JsonStore::read(JsonStore::publicPath('transaction_history.json')));
    }
}
