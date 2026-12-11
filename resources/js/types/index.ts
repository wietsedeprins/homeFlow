/**
 * Props shared with every Inertia page (see App\Http\Middleware\HandleInertiaRequests::share).
 */
export interface AuthUser {
    id: string;
    name: string;
    email: string;
    emailVerified: boolean;
}

export interface OrganizationSummary {
    id: string;
    name: string;
}

export interface CurrentOrganization extends OrganizationSummary {
    role: OrganizationRole;
    roleLabel: string;
    can: {
        update: boolean;
        manageMembers: boolean;
        viewCustomers: boolean;
        viewAllWorkOrders: boolean;
        manageBilling: boolean;
    };
    billing: {
        state: BillingState;
        stateLabel: string;
        readOnly: boolean;
        usableUntil: string | null;
    };
}

export type BillingState = 'trial' | 'active' | 'grace' | 'cancelling' | 'read_only';

export type OrganizationRole = 'owner' | 'admin' | 'manager' | 'technician' | 'viewer';

export interface RoleOption {
    value: OrganizationRole;
    label: string;
}

export interface SharedPageProps {
    appName: string;
    auth: { user: AuthUser | null };
    organizations: OrganizationSummary[];
    currentOrganization: CurrentOrganization | null;
    flash: {
        success: string | null;
        error: string | null;
        status: string | null;
    };
}

export interface Option {
    value: string;
    label: string;
}

/** Laravel's LengthAwarePaginator as serialized by Inertia. */
export interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: { url: string | null; label: string; active: boolean }[];
}

/** A document in lists and on its detail page (never the storage location). */
export interface DocumentSummary {
    id: string;
    title: string;
    typeLabel: string;
    documentDate: string | null;
    visibility: 'all' | 'owners';
    visibilityLabel: string;
    mimeType: string;
    sizeBytes: number;
    isPreviewable: boolean;
    /** False until the malware scan reported the file clean (ADR 0017). */
    isAvailable: boolean;
    scanStatus: 'pending' | 'clean' | 'infected' | 'failed';
    scanStatusLabel: string;
    isImage: boolean;
    isArchived: boolean;
    uploadedAt: string;
}

/** A maintenance task in lists and on its page. */
export interface MaintenanceTaskSummary {
    id: string;
    title: string;
    dueOn: string;
    status: 'planned' | 'completed' | 'cancelled';
    statusLabel: string;
    isOverdue: boolean;
    completedOn: string | null;
    frequency: string;
}

export type WorkOrderStatus = 'new' | 'scheduled' | 'in_progress' | 'completed' | 'cancelled';

/** A work order in lists (ADR 0012). */
export interface WorkOrderSummary {
    id: string;
    reference: string;
    title: string;
    status: WorkOrderStatus;
    statusLabel: string;
    priority: 'low' | 'normal' | 'high' | 'urgent';
    priorityLabel: string;
    scheduledOn: string | null;
    isOpen: boolean;
    organizationName?: string;
}
