<?php

namespace App\Http\Controllers;

use App\Support\HomepagePreview;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(HomepagePreview $preview): View
    {
        return view('home', $preview->data());
    }
}
