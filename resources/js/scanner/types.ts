export type ScanSource = 'web_camera' | 'keyboard' | 'manual' | 'image_upload' | 'android_native' | 'terminal' | 'offline_cache';

export interface NormalizedScanResult {
    barcodeValue: string;
    barcodeFormat: string;
    scanSource: ScanSource;
    timestamp: string;
}

export interface ScannerAdapter {
    readonly source: ScanSource;
    start(onScan: (result: NormalizedScanResult) => void, onError?: (error: ScannerError) => void): Promise<void>;
    stop(): void;
}

export interface ScannerError {
    code: 'permission_denied' | 'no_camera' | 'not_supported' | 'decode_failed' | 'unknown';
    message: string;
}

export interface ResolvedProduct {
    found: true;
    scan: {
        barcode_value: string;
        barcode_format: string;
        scan_source: ScanSource;
        timestamp: string;
    };
    match: {
        product: {
            id: number;
            name: string;
            sku?: string | null;
            type: string;
            selling_price: string;
            tax_rate?: string | null;
            track_inventory: boolean;
            allow_out_of_stock: boolean;
            has_variations: boolean;
            image_url?: string | null;
        };
        variation?: { id: number; name: string; sku?: string | null; selling_price: string } | null;
        location: { id: number; name: string };
        stock: { quantity: number; reserved: number; available: number };
        sellable: boolean;
    };
    offline?: boolean;
}

export interface UnknownScan {
    found: false;
    message: string;
    scan: ResolvedProduct['scan'];
}

export const normaliseScan = (barcodeValue: string, barcodeFormat: string, scanSource: ScanSource): NormalizedScanResult => ({
    barcodeValue: barcodeValue.trim(),
    barcodeFormat: barcodeFormat || 'unknown',
    scanSource,
    timestamp: new Date().toISOString(),
});
