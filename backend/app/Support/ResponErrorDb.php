<?php

namespace App\Support;

use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use PDOException;

/** Pembungkus Laravel untuk PenerjemahErrorDb. Dipasang di bootstrap/app.php. */
class ResponErrorDb
{
    public static function dari(QueryException $e): ?JsonResponse
    {
        $r = self::terjemah($e);
        if ($r === null) {
            return null;
        }
        $isi = ['message' => $r['pesan'], 'kode' => $r['kode']];
        if (config('app.debug') && $r['constraint']) {
            $isi['constraint'] = $r['constraint'];
        }
        return response()->json($isi, $r['status']);
    }

    /** Error yang kita kenali tidak perlu masuk log sebagai error server. */
    public static function dikenali(QueryException $e): bool
    {
        return self::terjemah($e) !== null;
    }

    private static function terjemah(QueryException $e): ?array
    {
        $prev = $e->getPrevious();
        $info = $e->errorInfo ?? ($prev instanceof PDOException ? $prev->errorInfo : null);
        if (! is_array($info) || count($info) < 3) {
            return null;
        }
        return PenerjemahErrorDb::terjemahkan((string) $info[0], (string) $info[2]);
    }
}
