<?php

namespace App\Http\Controllers;

class SearchQuestionsController extends Controller
{
    public function index()
    {
        return view('seach-for-questions.index');
    }
}
