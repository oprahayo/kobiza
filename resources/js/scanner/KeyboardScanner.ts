import { normaliseScan, NormalizedScanResult, ScannerAdapter, ScannerError } from './types';

export class KeyboardScanner implements ScannerAdapter {
    readonly source = 'keyboard' as const;
    private buffer = '';
    private startedAt = 0;
    private lastKeyAt = 0;
    private onScan?: (result: NormalizedScanResult) => void;

    constructor(private maxInterKeyMs = 80, private minLength = 3) {}

    async start(onScan: (result: NormalizedScanResult) => void, _onError?: (error: ScannerError) => void): Promise<void> {
        this.onScan = onScan;
        window.addEventListener('keydown', this.handleKey, true);
    }

    stop(): void {
        window.removeEventListener('keydown', this.handleKey, true);
        this.reset();
    }

    private handleKey = (event: KeyboardEvent) => {
        const now = performance.now();
        if (event.key === 'Enter') {
            const duration = now - this.startedAt;
            const average = this.buffer.length > 1 ? duration / this.buffer.length : duration;
            if (this.buffer.length >= this.minLength && average <= this.maxInterKeyMs) {
                event.preventDefault();
                event.stopPropagation();
                this.onScan?.(normaliseScan(this.buffer, 'unknown', 'keyboard'));
            }
            this.reset();
            return;
        }
        if (event.key.length !== 1 || event.ctrlKey || event.metaKey || event.altKey) return;
        if (!this.lastKeyAt || now - this.lastKeyAt > this.maxInterKeyMs) {
            this.buffer = '';
            this.startedAt = now;
        }
        this.buffer += event.key;
        this.lastKeyAt = now;
    };

    private reset(): void {
        this.buffer = '';
        this.startedAt = 0;
        this.lastKeyAt = 0;
    }
}
