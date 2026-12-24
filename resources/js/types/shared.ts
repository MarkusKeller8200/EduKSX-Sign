import type { AppFooterProps } from '@eduksx/ui';

/** Angaben, die jede Seite bekommt (app/Http/Middleware/HandleInertiaRequests.php). */
export type SharedProps = {
    name: string;
    auth: {
        user: { id: string; name: string; role: string };
        can: Record<string, boolean>;
    } | null;
    openRequests: number;
    flash: { status: string | null };
    testServices: ('signature' | 'seal' | 'sync')[];
    footer: AppFooterProps & { build?: string; stage?: string };
    errors: Record<string, string>;
};

export type Folder = {
    id: string;
    parent_id: string | null;
    name: string;
    system_folder: string | null;
    lock_version: number;
};

export type SignDocument = {
    id: string;
    folder_id: string | null;
    name: string;
    document_type: 'pdf' | 'word' | 'excel' | 'image' | 'text' | 'other';
    size_bytes: number;
    status: 'editable' | 'in_signing' | 'signed' | 'sealed';
    status_label: string;
    is_locked: boolean;
    sync_status: string;
    current_version: number;
    content_changed_at: string;
    lock_version: number;
};

export type Box = {
    page_index: number;
    x_percent: number;
    y_percent: number;
    width_percent: number;
    height_percent: number;
};

export type AnnotationType =
    | 'text'
    | 'comment'
    | 'date'
    | 'checkmark'
    | 'checkbox'
    | 'signature';

export type Annotation = Box & {
    annotation_type: AnnotationType | 'signature_field';
    content: string | null;
};

export type Participant = {
    position: number;
    user_id: string | null;
    display_name: string;
    email: string;
    participant_role: 'signer' | 'approver';
    role_label: string;
    status: string;
    status_label: string;
    acted_at: string | null;
    decline_reason: string | null;
};

export type ProcessField = Box & {
    participant: number;
    placeholder: string | null;
};

export type SignatureProcess = {
    id: string;
    number: string;
    title: string;
    source_name: string;
    document_id: string | null;
    result_document_id: string | null;
    status:
        | 'draft'
        | 'running'
        | 'completed'
        | 'declined'
        | 'withdrawn'
        | 'expired'
        | 'failed';
    status_label: string;
    signing_order: string;
    signature_level: string;
    signature_level_label: string;
    jurisdiction: string;
    due_on: string | null;
    reminder_days: number | null;
    message: string | null;
    seal_after: boolean;
    has_placeholders: boolean;
    page_count: number | null;
    source_module: string | null;
    result_sha256: string | null;
    failure_code: string | null;
    is_test: boolean;
    sent_at: string | null;
    completed_at: string | null;
    created_at: string;
    lock_version: number;
    participants: Participant[];
    fields?: ProcessField[];
    events?: { occurred_at: string; event_type: string; text: string }[];
};

export type SignRequest = {
    id: string;
    process_id: string;
    title: string;
    sender: string;
    source_module: string | null;
    message: string | null;
    due_on: string | null;
    participant_role: 'signer' | 'approver';
    status: string;
    status_label: string;
    received_at: string;
    signature_level: string;
    signature_level_label: string;
    is_test: boolean;
    signs_at_provider: boolean;
    page_count?: number | null;
    needs_code?: boolean;
    is_readable?: boolean;
    fields?: Box[];
    participants?: {
        display_name: string;
        role_label: string;
        status: string;
        status_label: string;
    }[];
};
