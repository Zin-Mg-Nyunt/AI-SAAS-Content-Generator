import type { UserRole } from './admin';

/** Signed-in user as shared on every page (HLD C2 users). */
export type User = {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    two_factor_enabled?: boolean;
    role: UserRole;
    /** False for Google-only accounts (they set a password via the reset email). */
    has_password: boolean;
    has_google: boolean;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type Auth = {
    user: User;
};

export type TwoFactorConfigContent = {
    title: string;
    description: string;
    buttonText: string;
};
