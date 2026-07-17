import { BrowserMultiFormatReader, IScannerControls } from '@zxing/browser';
import { BarcodeFormat, DecodeHintType, NotFoundException } from '@zxing/library';
import { normaliseScan, NormalizedScanResult, ScannerAdapter, ScannerError } from './types';

const zxingFormats = [
    BarcodeFormat.CODE_128,
    BarcodeFormat.EAN_13,
    BarcodeFormat.EAN_8,
    BarcodeFormat.UPC_A,
    BarcodeFormat.UPC_E,
    BarcodeFormat.QR_CODE,
    BarcodeFormat.DATA_MATRIX,
];

const nativeFormats = ['code_128', 'ean_13', 'ean_8', 'upc_a', 'upc_e', 'qr_code', 'data_matrix'];

export class WebCameraScanner implements ScannerAdapter {
    readonly source = 'web_camera' as const;
    private stream: MediaStream | null = null;
    private controls: IScannerControls | null = null;
    private animationFrame = 0;
    private stopped = false;

    constructor(private video: HTMLVideoElement, private deviceId?: string) {}

    async start(onScan: (result: NormalizedScanResult) => void, onError?: (error: ScannerError) => void): Promise<void> {
        this.stop();
        this.stopped = false;
        if (!window.isSecureContext && !['localhost', '127.0.0.1'].includes(window.location.hostname)) {
            onError?.({ code: 'not_supported', message: 'Camera scanning requires HTTPS.' });
            return;
        }
        if (!navigator.mediaDevices?.getUserMedia) {
            onError?.({ code: 'no_camera', message: 'No compatible camera was found on this device.' });
            return;
        }

        try {
            const Detector = (window as Window & { BarcodeDetector?: new (options: { formats: string[] }) => { detect: (source: CanvasImageSource) => Promise<{ rawValue: string; format: string }[]> } }).BarcodeDetector;
            if (Detector) {
                try {
                    await this.startNative(Detector, onScan);
                } catch (nativeError) {
                    const exception = nativeError as DOMException;
                    if (exception.name === 'NotAllowedError' || exception.name === 'SecurityError' || exception.name === 'NotFoundError') throw nativeError;
                    this.stop();
                    this.stopped = false;
                    await this.startZxing(onScan);
                }
            } else {
                await this.startZxing(onScan);
            }
        } catch (error) {
            const exception = error as DOMException;
            const denied = exception.name === 'NotAllowedError' || exception.name === 'SecurityError';
            onError?.({
                code: denied ? 'permission_denied' : exception.name === 'NotFoundError' ? 'no_camera' : 'unknown',
                message: denied ? 'Camera permission was denied. Allow camera access or enter the code manually.' : exception.name === 'NotFoundError' ? 'No camera is available. Connect a camera or enter the code manually.' : 'The camera could not start. Try another camera or manual entry.',
            });
        }
    }

    stop(): void {
        this.stopped = true;
        cancelAnimationFrame(this.animationFrame);
        this.controls?.stop();
        this.controls = null;
        this.stream?.getTracks().forEach((track) => track.stop());
        this.stream = null;
        if (this.video) this.video.srcObject = null;
    }

    async setTorch(enabled: boolean): Promise<boolean> {
        try {
            if (this.controls?.switchTorch) await this.controls.switchTorch(enabled);
            else await this.videoTrack()?.applyConstraints({ advanced: [{ torch: enabled } as MediaTrackConstraintSet] });
            return true;
        } catch { return false; }
    }

    async setZoom(value: number): Promise<boolean> {
        try {
            await this.videoTrack()?.applyConstraints({ advanced: [{ zoom: value } as MediaTrackConstraintSet] });
            return true;
        } catch { return false; }
    }

    capabilities(): { torch: boolean; minZoom?: number; maxZoom?: number; zoomStep?: number } {
        const capabilities = this.videoTrack()?.getCapabilities() as MediaTrackCapabilities & { torch?: boolean; zoom?: { min: number; max: number; step: number } } | undefined;
        return { torch: Boolean(capabilities?.torch), minZoom: capabilities?.zoom?.min, maxZoom: capabilities?.zoom?.max, zoomStep: capabilities?.zoom?.step };
    }

    static async cameras(): Promise<MediaDeviceInfo[]> {
        if (!navigator.mediaDevices?.enumerateDevices) return [];
        return (await navigator.mediaDevices.enumerateDevices()).filter((device) => device.kind === 'videoinput');
    }

    static async decodeImage(file: File): Promise<NormalizedScanResult> {
        const url = URL.createObjectURL(file);
        try {
            const Detector = (window as any).BarcodeDetector;
            if (Detector) {
                try {
                    const image = await createImageBitmap(file);
                    const codes = await new Detector({ formats: nativeFormats }).detect(image);
                    image.close();
                    if (codes[0]?.rawValue) return normaliseScan(codes[0].rawValue, codes[0].format, 'image_upload');
                } catch { /* Fall through to ZXing when the native detector cannot decode this format. */ }
            }
            const hints = new Map();
            hints.set(DecodeHintType.POSSIBLE_FORMATS, zxingFormats);
            const result = await new BrowserMultiFormatReader(hints).decodeFromImageUrl(url);
            return normaliseScan(result.getText(), formatName(result.getBarcodeFormat()), 'image_upload');
        } finally {
            URL.revokeObjectURL(url);
        }
    }

    private async startNative(Detector: new (options: { formats: string[] }) => { detect: (source: CanvasImageSource) => Promise<{ rawValue: string; format: string }[]> }, onScan: (result: NormalizedScanResult) => void): Promise<void> {
        this.stream = await navigator.mediaDevices.getUserMedia({
            video: this.deviceId ? { deviceId: { exact: this.deviceId } } : { facingMode: { ideal: 'environment' } },
            audio: false,
        });
        this.video.srcObject = this.stream;
        await this.video.play();
        const detector = new Detector({ formats: nativeFormats });
        const detect = async () => {
            if (this.stopped) return;
            try {
                const codes = await detector.detect(this.video);
                if (codes[0]?.rawValue) onScan(normaliseScan(codes[0].rawValue, codes[0].format, 'web_camera'));
            } catch { /* A frame can fail while the camera is focusing. */ }
            this.animationFrame = requestAnimationFrame(detect);
        };
        this.animationFrame = requestAnimationFrame(detect);
    }

    private async startZxing(onScan: (result: NormalizedScanResult) => void): Promise<void> {
        const hints = new Map();
        hints.set(DecodeHintType.POSSIBLE_FORMATS, zxingFormats);
        const reader = new BrowserMultiFormatReader(hints, { delayBetweenScanAttempts: 80, delayBetweenScanSuccess: 350 });
        this.controls = await reader.decodeFromConstraints({
            video: this.deviceId ? { deviceId: { exact: this.deviceId } } : { facingMode: { ideal: 'environment' } },
            audio: false,
        }, this.video, (result, error) => {
            if (result) onScan(normaliseScan(result.getText(), formatName(result.getBarcodeFormat()), 'web_camera'));
            if (error && !(error instanceof NotFoundException)) { /* Keep the continuous scanner alive. */ }
        });
    }

    private videoTrack(): MediaStreamTrack | undefined {
        return this.stream?.getVideoTracks()[0] ?? (this.video.srcObject as MediaStream | null)?.getVideoTracks()[0];
    }
}

function formatName(format: BarcodeFormat): string {
    return String(BarcodeFormat[format] ?? 'unknown').toLowerCase();
}
