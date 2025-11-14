<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Cache;

class TestController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function test()
    {
        Cache::put('test', '123', 60);
        Cache::get('test');
        
        Redis::set('test', '123');
        return response()->json([
            'success' => true,
            'message' => 'Test',
            'data' => Redis::get('test'),
        ]);
    }
}
