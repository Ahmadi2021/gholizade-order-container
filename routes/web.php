<?php

use Illuminate\Support\Facades\Route;
use App\Services\Saman;
/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/', function () {
    $saman=new Saman(1,"gateway","231231232231312");
    $saman->setPrice(10000);
    $saman->sendRequest();
});
