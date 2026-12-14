<?php

declare(strict_types=1);

namespace Igniter\Orange\Http\Controllers;

use Igniter\Cart\Facades\Cart;
use Igniter\User\Actions\LogoutCustomer;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Redirect;

class Logout extends Controller
{
    public function __invoke()
    {
        Cart::keepSession(function(): void {
            resolve(LogoutCustomer::class)->handle();
        });

        // Asset requests (the combined /_assets/ files) also become the session's previous URL
        if (str_starts_with((string)parse_url(url()->previous(), PHP_URL_PATH), '/_assets/')) {
            return Redirect::to(page_url('home'));
        }

        return Redirect::back();
    }
}
