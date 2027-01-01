<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Directory;
use Illuminate\Http\JsonResponse;

/**
 * 国家职业资格目录（前台公开）。
 */
class DirectoryController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json(['directory' => Directory::payload()]);
    }
}
