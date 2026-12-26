<?php

namespace App\Http\Controllers;

use App\Services\DurgHome;
use Illuminate\Http\Request;

/* DURG-CMS 3.1: the home page after sign-in */
class HomeController extends Controller
{
    public function index(Request $request, DurgHome $home)
    {
        return view('home', $home->build($request->user()));
    }
}
