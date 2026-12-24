<?php

namespace App\Http\Controllers;

class PasswordController extends Controller
{
    public function renew()
    {
        return view('password.renew');
    }
}
