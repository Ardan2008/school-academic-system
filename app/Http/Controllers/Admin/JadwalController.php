<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\View\View;

class JadwalController extends PengelolaanJadwalController
{
    public function index(Request $request): View
    {
        return view('dashboard.admin.jadwal-mengajar.index', $this->dataIndex($request, 'guru'));
    }
}
