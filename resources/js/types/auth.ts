export type Role = 'learner' | 'trainer' | 'manager' | 'proctor' | 'admin';

export type User = {
    id: number;
    name: string;
    email: string;
    locale: string;
    avatar?: string;
    two_factor_enabled: boolean;
    roles: Role[];
    role_label: string;
    home: string;
    institution: { id: number; name: string; city: string | null } | null;
};

export type Auth = {
    user: User | null;
};

export type TwoFactorConfigContent = {
    title: string;
    description: string;
    buttonText: string;
};
