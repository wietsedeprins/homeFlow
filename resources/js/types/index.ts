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
    };
}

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
