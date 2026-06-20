export type UserRole = 'manager' | 'pharmacist';

export type User = {
    id: number;
    name: string;
    email: string;
    role: UserRole;
    avatar?: string;
    email_verified_at: string | null;
    two_factor_enabled?: boolean;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type Auth = {
    user: User;
};

export type Room = {
    id: number;
    name: string;
    code: string;
    x?: number | null;
    y?: number | null;
    orientation_w?: number | null;
    aliases?: string[] | null;
    building: string | null;
    floor: string | null;
    is_active: boolean;
};

export type Medication = {
    id: number;
    name: string;
    code: string;
    is_active: boolean;
};

export type OrderStatus = 'pending' | 'in_transit' | 'delivered' | 'cancelled';

export type Order = {
    id: number;
    reference: string;
    status: OrderStatus;
    created_by: number;
    departure_room_id: number | null;
    arrival_room_id: number;
    expected_delivery_at: string;
    content: string | null;
    notes: string | null;
    planned_sequence: number | null;
    dt_salle_id_depart: string | null;
    dt_salle_id_arrivee: string | null;
    dt_date_depart: string | null;
    dt_date_arrivee: string | null;
    dt_duree: { annee: number | null; mois: number | null; jour: number | null; heure: number | null; minute: number | null };
    cancelled_at: string | null;
    delivered_at: string | null;
    created_at: string;
    departureRoom?: Room;
    arrivalRoom?: Room;
    creator?: User;
};

export type DeliveryPlan = {
    id: number;
    sequence: number[];
    estimated_times: Record<string, { sequence: number; predicted_minutes: number; departure_room: string; arrival_room: string }>;
    current_room_id: number | null;
    status: 'active' | 'completed';
    updated_at: string;
};

/* @chisel-passkeys */
export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    created_at_diff: string;
    last_used_at_diff: string | null;
};
/* @end-chisel-passkeys */

export type TwoFactorSetupData = {
    svg: string;
    url: string;
};

export type TwoFactorSecretKey = {
    secretKey: string;
};
