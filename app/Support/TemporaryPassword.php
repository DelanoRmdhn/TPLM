<?php

namespace App\Support;

use App\Models\User;

/**
 * Kata sandi awal/sementara yang mudah dibaca anak SD:
 * 8 karakter huruf kecil + angka, tanpa huruf/angka yang mirip (0/o, 1/l/i).
 */
class TemporaryPassword
{
    private const CHARS = 'abcdefghjkmnpqrstuvwxyz23456789';

    public static function generate(int $length = 8): string
    {
        $max = strlen(self::CHARS) - 1;
        $password = '';

        for ($i = 0; $i < $length; $i++) {
            $password .= self::CHARS[random_int(0, $max)];
        }

        return $password;
    }

    /**
     * PB-04: reset kata sandi (oleh admin atau wali kelas). Pengguna wajib menggantinya saat login berikutnya.
     * Hasil: kata sandi sementara untuk ditampilkan sekali kepada yang mereset.
     */
    public static function assignTo(User $user): string
    {
        $password = self::generate();
        $user->update(['password' => $password, 'must_change_password' => true]);

        return $password;
    }
}
