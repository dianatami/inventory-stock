<?php

namespace App\Http\Controllers;

use App\Models\MasterDataActivity;

class MasterDataActivityController extends Controller
{
    public function index()
    {
        $activities = MasterDataActivity::latest('created_at')
            ->latest('id')
            ->paginate(20);

        return view('master-data-activities.index', compact('activities'));
    }
}
