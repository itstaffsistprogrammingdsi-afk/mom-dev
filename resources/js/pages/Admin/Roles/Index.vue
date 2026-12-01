<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/AppLayout.vue';
import { roleLabels } from '@/lib/labels';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/vue3';
import { Check, Minus } from 'lucide-vue-next';

interface Role {
    value: string;
    label: string;
    description: string;
}

const props = defineProps<{
    roles: Role[];
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Peran & Akses', href: '/admin/peran' }];

const capabilities: { label: string; roles: string[] }[] = [
    { label: 'Melihat dashboard dan dokumen sesuai hak akses', roles: ['super_admin', 'admin', 'manager', 'notulis', 'member', 'reader'] },
    { label: 'Membuat dan menyunting draf dokumen', roles: ['super_admin', 'admin', 'manager', 'notulis'] },
    { label: 'Memfinalkan dokumen', roles: ['super_admin', 'admin', 'manager', 'notulis'] },
    { label: 'Menyunting dokumen setelah final', roles: ['super_admin', 'admin'] },
    { label: 'Menyunting dokumen pada divisi yang dikelola', roles: ['manager'] },
    { label: 'Mengelola tindak lanjut pada dokumen draf', roles: ['super_admin', 'admin', 'manager', 'notulis'] },
    { label: 'Memberi tugas ke seluruh pengguna', roles: ['super_admin', 'admin'] },
    { label: 'Memberi tugas ke anggota divisi sendiri', roles: ['manager'] },
    { label: 'Memperbarui status tugas sendiri sebagai PIC', roles: ['super_admin', 'admin', 'manager', 'notulis', 'member'] },
    { label: 'Menjalankan resume AI dan menerapkannya', roles: ['super_admin', 'admin', 'manager', 'notulis'] },
    { label: 'Mengelola pengguna, divisi, topik, dan template', roles: ['super_admin', 'admin'] },
    { label: 'Mengunci dan membuka kunci dokumen', roles: ['super_admin', 'admin'] },
    { label: 'Melihat audit log', roles: ['super_admin', 'admin'] },
    { label: 'Menerima notifikasi saat di-tag atau diberi tugas', roles: ['super_admin', 'admin', 'manager', 'notulis', 'member', 'reader'] },
];
</script>

<template>
    <Head title="Peran & Akses" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-col gap-section p-page lg:p-page-lg">
            <PageHeader
                title="Peran & Hak Akses"
                description="Peran mengikuti hierarki Tracko: Super Admin lintas divisi, Manajer pada divisinya, dan peran operasional lainnya."
            />

            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <Card v-for="role in props.roles" :key="role.value">
                    <CardHeader class="pb-2">
                        <CardTitle class="text-base">{{ role.label }}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <p class="text-sm text-muted-foreground">{{ role.description }}</p>
                    </CardContent>
                </Card>
            </div>

            <Card class="min-w-0">
                <CardHeader><CardTitle class="text-base">Matriks hak akses</CardTitle></CardHeader>
                <CardContent>
                    <div class="min-w-0 overflow-x-auto">
                        <table class="w-full min-w-[760px] text-sm">
                            <thead class="border-b border-border/60 text-left text-xs font-medium text-subtle-foreground">
                                <tr>
                                    <th class="py-3 pr-4">Kemampuan</th>
                                    <th v-for="role in props.roles" :key="role.value" class="px-3 py-3 text-center">
                                        {{ roleLabels[role.value] ?? role.label }}
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                <tr v-for="capability in capabilities" :key="capability.label">
                                    <td class="py-3 pr-4">{{ capability.label }}</td>
                                    <td v-for="role in props.roles" :key="role.value" class="px-3 py-3 text-center">
                                        <span
                                            class="inline-flex size-6 items-center justify-center rounded-full"
                                            :class="
                                                capability.roles.includes(role.value)
                                                    ? 'bg-success-soft text-success-strong'
                                                    : 'bg-muted text-muted-foreground'
                                            "
                                            :aria-label="capability.roles.includes(role.value) ? 'Diizinkan' : 'Tidak diizinkan'"
                                        >
                                            <Check v-if="capability.roles.includes(role.value)" class="size-4" aria-hidden="true" />
                                            <Minus v-else class="size-4" aria-hidden="true" />
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p class="mt-4 text-xs text-muted-foreground">
                        Hak baca tetap mengikuti tingkat kerahasiaan: terbuka, divisi, terbatas, atau rahasia. Super Admin dapat melihat seluruh
                        dokumen; Admin melihat seluruh dokumen kecuali rahasia yang tidak menunjuknya. Manajer melihat dokumen divisinya selain
                        dokumen rahasia yang tidak menunjuknya.
                    </p>
                    <p class="mt-2 text-xs text-muted-foreground">
                        Manajer ditentukan dari peran Manajer dan divisi yang dikelola. Samakan email Super Admin Meet-Go dengan Super Admin Tracko agar
                        scope penugasan dan integrasi tetap konsisten.
                    </p>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
