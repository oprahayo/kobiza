import { normaliseScan, NormalizedScanResult, ScannerAdapter, ScannerError } from './types';

declare global {
    interface Window {
        KobizaAndroidScanner?: { start: () => void; stop: () => void };
        KobizaTerminalScanner?: { start: () => void; stop: () => void };
    }
}

abstract class BridgeScanner implements ScannerAdapter {
    abstract readonly source: 'android_native' | 'terminal';
    abstract readonly eventName: string;
    abstract bridge(): { start: () => void; stop: () => void } | undefined;
    private onScan?: (result: NormalizedScanResult) => void;

    async start(onScan: (result: NormalizedScanResult) => void, onError?: (error: ScannerError) => void): Promise<void> {
        this.onScan = onScan;
        const bridge = this.bridge();
        if (!bridge) {
            onError?.({ code: 'not_supported', message: 'This native scanner bridge is not available on this device.' });
            return;
        }
        window.addEventListener(this.eventName, this.handle as EventListener);
        bridge.start();
    }

    stop(): void {
        window.removeEventListener(this.eventName, this.handle as EventListener);
        this.bridge()?.stop();
    }

    private handle = (event: CustomEvent<{ value: string; format?: string }>) => {
        if (event.detail?.value) this.onScan?.(normaliseScan(event.detail.value, event.detail.format ?? 'unknown', this.source));
    };
}

export class AndroidNativeScanner extends BridgeScanner {
    readonly source = 'android_native' as const;
    readonly eventName = 'kobiza:android-scan';
    bridge() { return window.KobizaAndroidScanner; }
}

export class TerminalScanner extends BridgeScanner {
    readonly source = 'terminal' as const;
    readonly eventName = 'kobiza:terminal-scan';
    bridge() { return window.KobizaTerminalScanner; }
}
