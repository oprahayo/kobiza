import { NormalizedScanResult } from './types';

export class ScanGuard {
    private last: { value: string; source: string; at: number } | null = null;

    accept(scan: NormalizedScanResult, now = Date.now()): boolean {
        const suppressionMs = scan.scanSource === 'web_camera' || scan.scanSource === 'image_upload' ? 1800 : 250;
        const duplicate = this.last
            && this.last.value === scan.barcodeValue
            && this.last.source === scan.scanSource
            && now - this.last.at < suppressionMs;

        if (duplicate) return false;
        this.last = { value: scan.barcodeValue, source: scan.scanSource, at: now };
        return true;
    }

    reset(): void {
        this.last = null;
    }
}
