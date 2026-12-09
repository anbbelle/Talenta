<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pengaturan extends Model
{

    protected $table = 'pengaturan';
    protected $primaryKey = 'kunci';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = false;

    // Kolom identity, generated, dan yang diisi trigger tidak boleh diisi dari aplikasi.
    protected $guarded = [];


}
