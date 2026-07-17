export interface QueuedPosSale {
    id: string;
    businessId: number;
    payload: Record<string, unknown>;
    status: 'waiting' | 'failed';
    error?: string;
    queuedAt: string;
}

const key = 'kobiza.pos.offline-sales';

export function queuePosSale(businessId: number, payload: Record<string, unknown>): QueuedPosSale {
    const sale: QueuedPosSale = { id: String(payload.client_reference), businessId, payload, status: 'waiting', queuedAt: new Date().toISOString() };
    save([...all().filter((item) => item.id !== sale.id), sale]);
    return sale;
}

export function pendingPosSales(businessId: number): QueuedPosSale[] {
    return all().filter((sale) => sale.businessId === businessId);
}

export async function syncPosSales(businessId: number): Promise<{ synced: number; failed: number }> {
    let synced = 0;
    let failed = 0;
    const sales = all();
    for (const sale of sales.filter((item) => item.businessId === businessId)) {
        try {
            const response = await postSale(sale.payload);
            if (!response.ok) {
                const payload = await response.json();
                sale.status = 'failed';
                sale.error = Object.values(payload.errors ?? { message: payload.message ?? 'Server revalidation failed.' }).flat()[0] as string;
                failed++;
            } else {
                const index = sales.findIndex((item) => item.id === sale.id);
                if (index >= 0) sales.splice(index, 1);
                synced++;
            }
        } catch {
            sale.status = 'waiting';
            sale.error = 'Waiting for a reliable connection.';
            failed++;
        }
        save(sales);
    }
    return { synced, failed };
}

export async function submitPosSale(payload: Record<string, unknown>): Promise<Response> {
    return postSale(payload);
}

function all(): QueuedPosSale[] {
    try { return JSON.parse(window.localStorage.getItem(key) ?? '[]') as QueuedPosSale[]; }
    catch { return []; }
}

function save(sales: QueuedPosSale[]) {
    window.localStorage.setItem(key, JSON.stringify(sales));
}

function postSale(payload: Record<string, unknown>): Promise<Response> {
    return fetch(route('api.pos.orders.sync'), {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '',
        },
        body: JSON.stringify(payload),
    });
}
