<?php

namespace App\Enums;

enum UserRole: string
{
    case SuperAdmin = 'super_admin';
    case Admin = 'admin';
    case Manager = 'manager';
    case Notulis = 'notulis';
    case Member = 'member';
    case Reader = 'reader';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin',
            self::Admin => 'Admin',
            self::Manager => 'Manajer',
            self::Notulis => 'Notulis',
            self::Member => 'Anggota',
            self::Reader => 'Pembaca',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Akses penuh ke seluruh sistem, seluruh divisi, dokumen, pengguna, dan tugas. Dapat memberi tugas ke siapa pun.',
            self::Admin => 'Akses penuh ke seluruh dokumen, pengguna, divisi, topik, template, dan audit log.',
            self::Manager => 'Akses penuh ke dokumen dan tugas divisinya. Dapat memberi tugas ke anggota divisinya.',
            self::Notulis => 'Membuat dan menyunting draf, memfinalkan dokumen, mengelola action item, dan menjalankan AI.',
            self::Member => 'Membaca dokumen sesuai hak akses, memperbarui status tugas sebagai PIC, dan menerima notifikasi.',
            self::Reader => 'Membaca dokumen dan ringkasan sesuai hak akses tanpa menyunting atau mengubah tugas.',
        };
    }
}
