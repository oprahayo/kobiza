import { NormalizedScanResult, ResolvedProduct, UnknownScan } from './types';

export type ScanMode = 'pos' | 'lookup' | 'inventory' | 'receiving' | 'event';
export type SyncState = 'online' | 'offline' | 'waiting' | 'failed' | 'synced';

interface CachePayload {
    business_id: number;
    location_id: number;
    generated_at: string;
    products: Array<ResolvedProduct['match'] & { codes: string[] }>;
}

export const cacheKey = (businessId: number, locationId: number) => `kobiza.scan-cache.${businessId}.${locationId}`;

export async function refreshScanCache(businessId: number, locationId: number, mode: ScanMode): Promise<CachePayload> {
    const response = await fetch(route('api.scans.cache', { location_id: locationId, mode }), { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    if (!response.ok) throw new Error('Unable to refresh the local product cache.');
    const payload = await response.json() as CachePayload;
    window.localStorage.setItem(cacheKey(businessId, locationId), JSON.stringify(payload));
    return payload;
}

export async function resolveProductScan(result: NormalizedScanResult, businessId: number, locationId: number, mode: ScanMode): Promise<any | UnknownScan> {
    if (!navigator.onLine) return resolveFromCache(result, businessId, locationId);
    try {
        const response = await fetch(route('api.scans.resolve'), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '',
            },
            body: JSON.stringify({
                barcode_value: result.barcodeValue,
                barcode_format: result.barcodeFormat,
                scan_source: result.scanSource,
                timestamp: result.timestamp,
                location_id: locationId,
                mode,
            }),
        });
        const payload = await response.json();
        if (response.status === 404) return payload as UnknownScan;
        if (!response.ok) throw new Error(payload.message ?? 'The barcode could not be resolved.');
        return payload as ResolvedProduct;
    } catch (error) {
        if (error instanceof TypeError) return resolveFromCache(result, businessId, locationId);
        throw error;
    }
}

function resolveFromCache(result: NormalizedScanResult, businessId: number, locationId: number): ResolvedProduct | UnknownScan {
    const cached = window.localStorage.getItem(cacheKey(businessId, locationId));
    const payload = cached ? JSON.parse(cached) as CachePayload : null;
    const code = result.barcodeValue.trim().toUpperCase();
    const match = payload?.products.find((product) => product.codes.includes(code));
    const scan = {
        barcode_value: result.barcodeValue,
        barcode_format: result.barcodeFormat,
        scan_source: 'offline_cache' as const,
        timestamp: result.timestamp,
    };
    if (!match) return { found: false, message: 'Product Not Found', scan };
    return { found: true, scan, match, offline: true };
}
