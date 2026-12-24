import type { LucideIcon } from 'lucide-vue-next';

export type UserRole = 'super_admin' | 'admin' | 'kepala_cabang' | 'manager' | 'spv' | 'notulis' | 'member' | 'reader';

export interface Auth {
    user: User;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavItem {
    title: string;
    url: string;
    icon?: LucideIcon;
    isActive?: boolean;
    badge?: number;
}

export interface SharedData {
    [key: string]: unknown;
    name: string;
    auth: Auth;
    notifications: { unread: number };
    preferences: {
        locale: 'id' | 'en';
        appearance: 'light' | 'dark' | 'system';
        timezone: string;
    };
    flash: { success?: string; error?: string };
    ziggy: {
        location: string;
        url: string;
        port: null | number;
        defaults: Record<string, unknown>;
        routes: Record<string, string>;
    };
}

export interface Division {
    id: number;
    name: string;
    short_name?: string | null;
    branch_id?: number | null;
    branch?: { id: number; name: string; code?: string | null } | null;
}

export interface Location {
    id: number;
    name: string;
    type: 'branch' | 'office' | 'clinic' | 'other';
    branch_id?: number | null;
    address?: string | null;
    city?: string | null;
    branch?: { id: number; name: string; code?: string | null } | null;
}

export interface User {
    id: number;
    name: string;
    email: string;
    role: UserRole;
    role_label: string;
    role_id: number | null;
    role_name: string;
    permissions: string[];
    is_super_admin: boolean;
    is_admin: boolean;
    is_manager: boolean;
    can_write_minutes: boolean;
    job_title: string | null;
    division_id: number | null;
    division?: Division | null;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
}

export interface RoleOption {
    id: number;
    name: string;
    value: UserRole;
    label: string;
    base_role: UserRole;
    is_system: boolean;
}

export interface RoleDefinition extends RoleOption {
    slug: string;
    description: string | null;
    permissions: string[];
    users_count: number;
}

export interface PermissionOption {
    value: string;
    label: string;
    group: string;
    baseline: boolean;
}

export interface E2eWrapper {
    __mom_e2e: 1;
    v: 1;
    nonce: string;
    ciphertext: string;
}

export interface E2eKeyMaterial {
    wrapped_key: string;
    kdf_salt: string;
    kdf_iterations: number;
    version: number;
}

export interface E2eDraft {
    enabled: boolean;
    password: string;
    confirm: string;
}

export interface Meeting {
    id: number;
    title: string;
    nomor_notulensi: string | null;
    editor_mode: 'docs' | 'sheet';
    is_e2e_encrypted?: boolean;
    document_type: string;
    meeting_type: string;
    status: 'draft' | 'final' | 'locked';
    confidentiality: 'open' | 'division' | 'restricted' | 'secret';
    priority: 'low' | 'medium' | 'urgent';
    scheduled_at: string | null;
    location: string | null;
    location_id?: number | null;
    business_location?: Location | null;
    content_revision?: number;
    meeting_link: string | null;
    agenda: string | null;
    content: Record<string, unknown> | null;
    division?: Division | null;
    approver_name?: string | null;
    approver_id?: number | null;
    creator?: { id: number; name: string; job_title?: string | null } | null;
    approved_by?: { id: number; name: string; job_title?: string | null } | null;
    approver?: { id: number; name: string; job_title?: string | null } | null;
    notetaker?: { id: number; name: string; job_title?: string | null } | null;
    notetaker_id?: number | null;
    notetaker_name: string | null;
    created_by: number;
    finalized_at: string | null;
    tracko_card_id: string | null;
    tracko_board_id: string | null;
    tracko_campaign_id: string | null;
    tracko_workspace_id: string | null;
    tracko_board_name: string | null;
    tracko_card_url: string | null;
    tracko_pushed_at: string | null;
    tracko_pushed_by: number | null;
    tracko_sync_status: 'idle' | 'queued' | 'processing' | 'completed' | 'partial' | 'failed';
    tracko_sync_error: string | null;
    tracko_synced_at: string | null;
    tracko_attachments_total: number;
    tracko_attachments_synced: number;
    tracko_tasks_total: number;
    tracko_tasks_created: number;
}

export interface Tag {
    id: number;
    type: 'person' | 'division' | 'topic';
    target_id: number | null;
    target_name: string | null;
}

export interface MeetingSignature {
    role: 'creator' | 'approver';
    name: string | null;
    url: string;
    signed_at: string | null;
}

export type MeetingSignatures = Partial<Record<'creator' | 'approver', MeetingSignature>>;

export type MeetingEditRequestStatus = 'pending' | 'approved' | 'rejected' | 'revoked';

export interface MeetingEditRequest {
    id: number;
    meeting_id: number;
    user_id: number;
    status: MeetingEditRequestStatus;
    message: string | null;
    reviewed_by: number | null;
    reviewed_at: string | null;
    created_at: string;
    updated_at: string;
    user?: { id: number; name: string; job_title?: string | null; role?: UserRole } | null;
    reviewer?: { id: number; name: string } | null;
}

export interface Participant {
    id: number;
    user_id: number | null;
    name: string | null;
    email: string | null;
    attendance: 'invited' | 'present' | 'absent' | 'excused';
    source?: string | null;
    user?: { id: number; name: string; email: string; job_title?: string | null; role?: UserRole } | null;
}

export interface Decision {
    id: number;
    content: string;
    decided_at: string | null;
    topic?: { id: number; name: string; slug: string } | null;
}

export interface ActionItemFeedback {
    id: number;
    action_item_id: number;
    user_id: number | null;
    body: string;
    photo_url?: string | null;
    photo_original_name?: string | null;
    response_status: 'acknowledged' | 'scheduled' | 'in_progress' | 'blocked' | 'done' | 'need_help';
    response_status_label: string;
    created_at: string;
    user?: { id: number; name: string; job_title?: string | null; role?: UserRole } | null;
}

export interface ActionItem {
    id: number;
    title: string;
    description: string | null;
    notes?: string | null;
    is_encrypted?: boolean;
    can_view_content?: boolean;
    created_by?: number | null;
    due_date: string | null;
    status: 'new' | 'in_progress' | 'done' | 'cancelled';
    priority: 'low' | 'medium' | 'urgent';
    is_overdue?: boolean;
    is_owned?: boolean;
    response_time_hours?: number | null;
    overdue_hours?: number | null;
    response_hours?: number | null;
    response_due_at?: string | null;
    is_response_overdue?: boolean;
    response_overdue_hours?: number | null;
    first_responded_at?: string | null;
    status_changed_at?: string | null;
    status_changed_by?: { id: number; name: string } | null;
    source: string;
    completed_at: string | null;
    meeting?: { id: number; title: string; scheduled_at?: string | null; confidentiality?: string | null } | null;
    pic_id?: number | null;
    pic?: { id: number; name: string; job_title?: string | null; role?: UserRole } | null;
    pic_name: string | null;
    division?: Division | null;
    feedback?: ActionItemFeedback[];
    tracko_card_id: string | null;
    tracko_board_id: string | null;
    tracko_campaign_id: string | null;
    tracko_workspace_id: string | null;
    tracko_board_name: string | null;
    tracko_card_url: string | null;
    tracko_pushed_at: string | null;
    tracko_pushed_by: number | null;
}

export type QuickNoteResponseStatus = 'acknowledged' | 'scheduled' | 'in_progress' | 'blocked' | 'done' | 'need_help';

export interface QuickNoteMention {
    id: number;
    quick_note_id: number;
    user_id: number | null;
    response_hours: number;
    due_at: string | null;
    response_status: QuickNoteResponseStatus | null;
    response_status_label: string | null;
    response_body: string | null;
    responded_at: string | null;
    is_overdue: boolean;
    is_late: boolean;
    response_time_hours: number | null;
    overdue_hours: number | null;
    user?: { id: number; name: string; email?: string; job_title?: string | null; role?: UserRole } | null;
}

export interface QuickNote {
    id: number;
    user_id: number;
    division_id: number | null;
    confidentiality: 'open' | 'division' | 'restricted' | 'secret';
    division?: Division | null;
    title: string;
    content: Record<string, unknown> | null;
    content_text: string | null;
    photo_url: string | null;
    photo_original_name: string | null;
    created_at: string;
    updated_at: string;
    creator?: { id: number; name: string; job_title?: string | null; role?: UserRole } | null;
    mentions?: QuickNoteMention[];
}

export type BreadcrumbItemType = BreadcrumbItem;
