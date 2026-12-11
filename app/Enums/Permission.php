<?php

namespace App\Enums;

enum Permission: string
{
    case MeetingsView = 'meetings.view';
    case MeetingsCreate = 'meetings.create';
    case MeetingsFinalize = 'meetings.finalize';
    case MeetingsUpdateFinal = 'meetings.update_final';
    case MeetingsUpdateManaged = 'meetings.update_managed';
    case MeetingsLock = 'meetings.lock';
    case MeetingsShare = 'meetings.share';
    case MeetingsChangeConfidentiality = 'meetings.change_confidentiality';
    case MeetingsDelete = 'meetings.delete';
    case MeetingsAi = 'meetings.ai';
    case MeetingsPushTracko = 'meetings.push_tracko';
    case ActionItemsManage = 'action_items.manage';
    case TasksAssignAll = 'tasks.assign_all';
    case TasksAssignDivision = 'tasks.assign_division';
    case TasksUpdateOwn = 'tasks.update_own';
    case QuickNotesCreate = 'quick_notes.create';
    case QuickNotesManageAll = 'quick_notes.manage_all';
    case AdminManage = 'admin.manage';
    case AdminAudit = 'admin.audit';
    case AdminRoles = 'admin.roles';
    case NotificationsReceive = 'notifications.receive';

    public function label(): string
    {
        return match ($this) {
            self::MeetingsView => 'Melihat dashboard dan dokumen sesuai hak akses',
            self::MeetingsCreate => 'Membuat dan menyunting draf dokumen',
            self::MeetingsFinalize => 'Memfinalkan dokumen',
            self::MeetingsUpdateFinal => 'Menyunting dokumen setelah final',
            self::MeetingsUpdateManaged => 'Menyunting dokumen pada cabang/divisi yang dikelola',
            self::MeetingsLock => 'Mengunci dan membuka kunci dokumen',
            self::MeetingsShare => 'Membagikan dokumen',
            self::MeetingsChangeConfidentiality => 'Mengubah tingkat kerahasiaan dokumen',
            self::MeetingsDelete => 'Menghapus dokumen',
            self::MeetingsAi => 'Menjalankan resume AI dan menerapkannya',
            self::MeetingsPushTracko => 'Mengirim dokumen/tugas ke Tracko',
            self::ActionItemsManage => 'Mengelola tindak lanjut pada dokumen',
            self::TasksAssignAll => 'Memberi tugas ke seluruh pengguna dalam scope',
            self::TasksAssignDivision => 'Memberi tugas ke anggota cabang/divisi sendiri',
            self::TasksUpdateOwn => 'Memperbarui status tugas sendiri sebagai PIC',
            self::QuickNotesCreate => 'Membuat catatan cepat',
            self::QuickNotesManageAll => 'Mengelola semua catatan cepat',
            self::AdminManage => 'Mengelola pengguna, divisi, topik, dan template',
            self::AdminAudit => 'Melihat audit log',
            self::AdminRoles => 'Mengelola peran & akses',
            self::NotificationsReceive => 'Menerima notifikasi saat di-tag atau diberi tugas',
        };
    }

    public function group(): string
    {
        return match ($this) {
            self::MeetingsView,
            self::MeetingsCreate,
            self::MeetingsFinalize,
            self::MeetingsUpdateFinal,
            self::MeetingsUpdateManaged,
            self::MeetingsLock,
            self::MeetingsShare,
            self::MeetingsChangeConfidentiality,
            self::MeetingsDelete,
            self::MeetingsAi,
            self::MeetingsPushTracko => 'Dokumen',
            self::ActionItemsManage,
            self::TasksAssignAll,
            self::TasksAssignDivision,
            self::TasksUpdateOwn => 'Tugas',
            self::QuickNotesCreate,
            self::QuickNotesManageAll => 'Catatan Cepat',
            self::AdminManage,
            self::AdminAudit,
            self::AdminRoles => 'Administrasi',
            self::NotificationsReceive => 'Notifikasi',
        };
    }

    public function isBaseline(): bool
    {
        return in_array($this, [self::MeetingsView, self::NotificationsReceive], true);
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (self $permission) => $permission->value, self::cases());
    }

    /**
     * @return array<int, string>
     */
    public static function baselineValues(): array
    {
        return array_values(array_map(
            fn (self $permission) => $permission->value,
            array_filter(self::cases(), fn (self $permission) => $permission->isBaseline()),
        ));
    }

    /**
     * @return array<int, array{value: string, label: string, group: string, baseline: bool}>
     */
    public static function options(): array
    {
        return array_map(fn (self $permission) => [
            'value' => $permission->value,
            'label' => $permission->label(),
            'group' => $permission->group(),
            'baseline' => $permission->isBaseline(),
        ], self::cases());
    }
}
