export interface User {
    id: number;
    name: string;
    first_name?: string;
    last_name?: string;
    email: string;
    phone?: string;
    nationality?: string;
    is_platform_admin?: boolean;
    email_verified_at?: string;
}

export interface BusinessSummary {
    id: number;
    name: string;
    slug: string;
    store_slug?: string | null;
    public_token?: string | null;
    onboarding_complete: boolean;
}

export interface CurrentBusiness {
    id: number;
    name: string;
    slug: string;
    store_slug?: string | null;
    public_token?: string | null;
    country: string;
    currency: string;
    business_type?: string | null;
    brand_color: string;
    logo_path?: string | null;
    registration_status?: string;
    cac_registered?: boolean;
    cac_number?: string | null;
    registered_name?: string | null;
    cac_verified_at?: string | null;
}

export type PageProps<
    T extends Record<string, unknown> = Record<string, unknown>,
> = T & {
    auth: {
        user: User;
        businesses: BusinessSummary[];
        currentBusiness: CurrentBusiness | null;
        permissions: string[];
    };
    flash: {
        success?: string;
        error?: string;
    };
    workspaceSetup: {
        completed: number;
        total: number;
        progress: number;
        steps: { label: string; description: string; complete: boolean; href: string; target: string }[];
    };
    notificationSummary: { unread: number };
};
