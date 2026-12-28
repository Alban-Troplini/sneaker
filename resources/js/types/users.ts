export type ManagedUser = {
    id: number;
    name: string;
    email: string | null;
    role_id: number;
    role: string;
    active: boolean;
    has_password: boolean;
    has_pin: boolean;
};

export type RoleOption = {
    id: number;
    name: string;
};
