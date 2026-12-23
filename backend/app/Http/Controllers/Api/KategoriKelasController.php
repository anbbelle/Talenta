<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Kategori;
use Illuminate\Http\JsonResponse;

class KategoriKelasController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => array_map(fn ($k) => ['id_kategori' => $k, 'nama_kategori' => $k], Kategori::SEMUA),
        ]);
    }
}
