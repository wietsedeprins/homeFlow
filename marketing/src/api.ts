/**
 * Calls to the HomeFlow app's public API (ADR 0018). No cookies are sent: the endpoints are
 * anonymous and CORS on the app only allows this site's origin.
 */
export const appUrl = (import.meta.env.VITE_APP_URL ?? '').replace(/\/+$/, '');

export interface PlanLimit {
    key: string;
    label: string;
    value: number | null;
}

export interface Plan {
    key: string;
    name: string;
    description: string | null;
    monthlyPriceCents: number | null;
    yearlyPriceCents: number | null;
    currency: string;
    limits: PlanLimit[];
}

export interface Option {
    value: string;
    label: string;
}

export interface PublicPlans {
    trialDays: number;
    priceNote: string;
    registerUrl: string;
    plans: Plan[];
    sectors: Option[];
}

let plansRequest: Promise<PublicPlans> | null = null;

/** Fetched once per page view, shared by the pricing section and the demo form. */
export function fetchPlans(): Promise<PublicPlans> {
    plansRequest ??= fetch(`${appUrl}/api/public/plans`, {
        headers: { Accept: 'application/json' },
        credentials: 'omit',
    }).then((response) => {
        if (!response.ok) {
            throw new Error(`Plans request failed: ${response.status}`);
        }

        return response.json() as Promise<PublicPlans>;
    });

    return plansRequest;
}

export interface DemoRequestPayload {
    name: string;
    email: string;
    company: string;
    phone: string;
    sector: string;
    message: string;
    website: string;
}

export type DemoRequestResult =
    | { ok: true }
    | { ok: false; errors: Record<string, string[]> }
    | { ok: false; tooMany: true }
    | { ok: false; failed: true };

export async function sendDemoRequest(payload: DemoRequestPayload): Promise<DemoRequestResult> {
    try {
        const response = await fetch(`${appUrl}/api/public/demo-requests`, {
            method: 'POST',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
            credentials: 'omit',
            body: JSON.stringify(payload),
        });

        if (response.status === 202) {
            return { ok: true };
        }

        if (response.status === 422) {
            const body = (await response.json()) as { errors?: Record<string, string[]> };

            return { ok: false, errors: body.errors ?? {} };
        }

        if (response.status === 429) {
            return { ok: false, tooMany: true };
        }
    } catch {
        // Network error: handled below.
    }

    return { ok: false, failed: true };
}
