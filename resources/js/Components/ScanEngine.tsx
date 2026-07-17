import { Link } from '@inertiajs/react';
import { FormEvent, useEffect, useRef, useState } from 'react';
import { KeyboardScanner } from '@/scanner/KeyboardScanner';
import { AndroidNativeScanner, TerminalScanner } from '@/scanner/NativeScannerAdapters';
import { refreshScanCache, resolveProductScan, ScanMode, SyncState } from '@/scanner/resolver';
import { normaliseScan, NormalizedScanResult, ResolvedProduct, ScannerError, UnknownScan } from '@/scanner/types';
import { WebCameraScanner } from '@/scanner/WebCameraScanner';
import { ScanGuard } from '@/scanner/ScanGuard';

interface Props {
    businessId: number;
    locationId: number;
    mode: ScanMode;
    continuous?: boolean;
    onResolved: (result: any) => void;
    onUndo?: () => void;
    lastScanned?: string | null;
}

export default function ScanEngine({ businessId, locationId, mode, continuous = false, onResolved, onUndo, lastScanned }: Props) {
    const [cameraOpen, setCameraOpen] = useState(false);
    const [manualOpen, setManualOpen] = useState(false);
    const [manualCode, setManualCode] = useState('');
    const [unknown, setUnknown] = useState<UnknownScan | null>(null);
    const [message, setMessage] = useState('Ready for camera, USB, Bluetooth or terminal scan.');
    const [syncState, setSyncState] = useState<SyncState>(navigator.onLine ? 'online' : 'offline');
    const [busy, setBusy] = useState(false);
    const duplicateGuard = useRef(new ScanGuard());

    useEffect(() => {
        const keyboard = new KeyboardScanner();
        const android = new AndroidNativeScanner();
        const terminal = new TerminalScanner();
        keyboard.start(handleScan);
        if (window.KobizaAndroidScanner) android.start(handleScan);
        if (window.KobizaTerminalScanner) terminal.start(handleScan);
        return () => { keyboard.stop(); android.stop(); terminal.stop(); };
    }, [businessId, locationId, mode]);

    useEffect(() => {
        let cancelled = false;
        const online = async () => {
            setSyncState('waiting');
            try { await refreshScanCache(businessId, locationId, mode); if (!cancelled) setSyncState('synced'); }
            catch { if (!cancelled) setSyncState('failed'); }
        };
        const offline = () => setSyncState('offline');
        if (navigator.onLine) online(); else offline();
        window.addEventListener('online', online);
        window.addEventListener('offline', offline);
        return () => { cancelled = true; window.removeEventListener('online', online); window.removeEventListener('offline', offline); };
    }, [businessId, locationId, mode]);

    async function handleScan(scan: NormalizedScanResult) {
        if (!duplicateGuard.current.accept(scan)) {
            setMessage('Duplicate scan controlled. Move the camera away or scan again after a moment.');
            return;
        }
        setBusy(true);
        setUnknown(null);
        setMessage(`Looking up ${scan.barcodeValue}…`);
        try {
            const result = await resolveProductScan(scan, businessId, locationId, mode);
            if (!result.found) {
                setUnknown(result);
                setMessage(mode === 'event' ? 'Ticket Not Found' : 'Product Not Found');
                feedback(false);
                return;
            }
            onResolved(result);
            const foundName = result.match.product?.name || result.match.event_ticket?.ticket_number || 'Code';
            setMessage(`${foundName}${result.match.variation ? ` · ${result.match.variation.name}` : ''} found${result.offline ? ' in offline cache' : ''}.`);
            feedback(true);
            if (!continuous) setCameraOpen(false);
        } catch (error) {
            setMessage((error as Error).message);
            feedback(false);
        } finally { setBusy(false); }
    }

    const submitManual = (event: FormEvent) => {
        event.preventDefault();
        if (!manualCode.trim()) return;
        handleScan(normaliseScan(manualCode, 'unknown', 'manual'));
        setManualCode('');
    };

    return <section className="rounded-3xl border border-[#FFD9C2] bg-white p-4 shadow-sm sm:p-5" aria-label="Kobiza Scan Engine">
        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"><div><div className="flex items-center gap-2"><span className="flex h-9 w-9 items-center justify-center rounded-xl bg-[#FFF1E8] text-[#FE6207]">⌗</span><div><h2 className="font-semibold text-[#040B26]">Kobiza Scan Engine</h2><p className="text-xs text-slate-500">{continuous ? 'Continuous scanning is on' : 'Single-scan mode'} · keyboard scanners are always ready</p></div></div></div><Status value={syncState} /></div>
        <div className="mt-4 grid grid-cols-2 gap-2 sm:flex"><button type="button" onClick={() => setCameraOpen(!cameraOpen)} className="min-h-11 rounded-xl bg-[#FE6207] px-4 text-sm font-semibold text-white">{cameraOpen ? 'Close camera' : 'Open camera'}</button><button type="button" onClick={() => setManualOpen(!manualOpen)} className="min-h-11 rounded-xl border border-slate-200 px-4 text-sm font-semibold text-slate-700">Enter manually</button>{onUndo && <button type="button" onClick={onUndo} disabled={!lastScanned} className="min-h-11 rounded-xl border border-slate-200 px-4 text-sm font-semibold text-slate-700 disabled:opacity-40">Undo last scan</button>}</div>
        {manualOpen && <form onSubmit={submitManual} className="mt-3 flex gap-2"><input value={manualCode} onChange={(event) => setManualCode(event.target.value)} className="input" placeholder="Enter barcode or SKU" autoFocus /><button disabled={busy} className="rounded-xl bg-[#040B26] px-4 text-sm font-semibold text-white">Find</button></form>}
        {cameraOpen && <CameraPanel continuous={continuous} onScan={handleScan} onClose={() => setCameraOpen(false)} />}
        <div className={`mt-3 rounded-xl px-3 py-2 text-sm ${unknown ? 'bg-amber-50 text-amber-800' : 'bg-slate-50 text-slate-600'}`}>{busy ? 'Resolving scan…' : message}{lastScanned && <span className="ml-2 font-semibold text-[#040B26]">Last: {lastScanned}</span>}</div>
        {unknown && <UnknownActions unknown={unknown} onScanAgain={() => { setUnknown(null); setCameraOpen(true); setMessage('Ready to scan again.'); }} onEnterManually={() => { setManualOpen(true); setCameraOpen(false); }} />}
    </section>;
}

function CameraPanel({ continuous, onScan, onClose }: { continuous: boolean; onScan: (scan: NormalizedScanResult) => void; onClose: () => void }) {
    const video = useRef<HTMLVideoElement>(null);
    const adapter = useRef<WebCameraScanner | null>(null);
    const [error, setError] = useState<ScannerError | null>(null);
    const [cameras, setCameras] = useState<MediaDeviceInfo[]>([]);
    const [deviceId, setDeviceId] = useState('');
    const [torch, setTorch] = useState(false);
    const [capabilities, setCapabilities] = useState<{ torch: boolean; minZoom?: number; maxZoom?: number; zoomStep?: number }>({ torch: false });

    useEffect(() => {
        if (!video.current) return;
        const scanner = new WebCameraScanner(video.current, deviceId || undefined);
        adapter.current = scanner;
        scanner.start((result) => { onScan(result); if (!continuous) scanner.stop(); }, setError).then(async () => {
            setCameras(await WebCameraScanner.cameras());
            setCapabilities(scanner.capabilities());
        });
        return () => scanner.stop();
    }, [deviceId]);

    const upload = async (file?: File) => {
        if (!file) return;
        setError(null);
        try { onScan(await WebCameraScanner.decodeImage(file)); }
        catch { setError({ code: 'decode_failed', message: 'No supported barcode was found in that image. Try a clearer photo.' }); }
    };

    return <div className="mt-4 overflow-hidden rounded-2xl bg-[#040B26] p-3 text-white"><div className="flex items-center justify-between"><p className="text-sm font-semibold">Camera scanner</p><button type="button" onClick={onClose} className="rounded-lg bg-white/10 px-2 py-1 text-xs">Cancel</button></div>
        {error ? <div className="mt-3 rounded-xl bg-amber-400/10 p-4 text-sm text-amber-100"><p className="font-semibold">{error.code === 'permission_denied' ? 'Camera permission denied' : error.code === 'no_camera' ? 'No camera found' : 'Camera unavailable'}</p><p className="mt-1">{error.message}</p></div> : <div className="relative mt-3 aspect-video overflow-hidden rounded-xl bg-black"><video ref={video} playsInline muted className="h-full w-full object-cover" /><div className="pointer-events-none absolute inset-[16%] rounded-2xl border-2 border-[#FE851D] shadow-[0_0_0_999px_rgba(4,11,38,.35)]" /><p className="absolute inset-x-0 bottom-3 text-center text-xs text-white/90">Hold the code inside the orange frame</p></div>}
        <div className="mt-3 flex flex-wrap gap-2">{cameras.length > 1 && <select aria-label="Choose camera" value={deviceId} onChange={(event) => setDeviceId(event.target.value)} className="rounded-lg border-white/10 bg-white/10 text-xs text-white"><option value="">Rear camera preferred</option>{cameras.map((camera, index) => <option key={camera.deviceId} value={camera.deviceId}>{camera.label || `Camera ${index + 1}`}</option>)}</select>}{capabilities.torch && <button type="button" onClick={async () => { const next = !torch; if (await adapter.current?.setTorch(next)) setTorch(next); }} className="rounded-lg bg-white/10 px-3 py-2 text-xs">{torch ? 'Torch off' : 'Torch on'}</button>}{capabilities.maxZoom && <label className="flex items-center gap-2 rounded-lg bg-white/10 px-3 text-xs">Zoom<input type="range" min={capabilities.minZoom} max={capabilities.maxZoom} step={capabilities.zoomStep} onChange={(event) => adapter.current?.setZoom(Number(event.target.value))} /></label>}<label className="cursor-pointer rounded-lg bg-white/10 px-3 py-2 text-xs">Upload barcode image<input type="file" accept="image/*" capture="environment" className="sr-only" onChange={(event) => upload(event.target.files?.[0])} /></label></div>
        <p className="mt-3 text-xs text-slate-300">If the room is dark, add light, move closer, or use the torch. Supports Code 128, EAN, UPC, QR and Data Matrix when the decoder can read them.</p>
    </div>;
}

function UnknownActions({ unknown, onScanAgain, onEnterManually }: { unknown: UnknownScan; onScanAgain: () => void; onEnterManually: () => void }) {
    const format = webFormat(unknown.scan.barcode_format);
    return <div className="mt-3 rounded-2xl border border-amber-200 bg-amber-50 p-4"><h3 className="font-semibold text-amber-900">Product Not Found</h3><p className="mt-1 break-all text-xs text-amber-700">{unknown.scan.barcode_value}</p><div className="mt-3 flex flex-wrap gap-2"><Link href={route('products.create', { barcode: unknown.scan.barcode_value, format })} className="rounded-xl bg-[#FE6207] px-3 py-2 text-xs font-semibold text-white">Create New Product</Link><Link href={route('products.index', { assign_barcode: unknown.scan.barcode_value, format })} className="rounded-xl border border-amber-300 bg-white px-3 py-2 text-xs font-semibold text-amber-900">Assign to Existing Product</Link><button type="button" onClick={onScanAgain} className="rounded-xl border border-amber-300 bg-white px-3 py-2 text-xs font-semibold text-amber-900">Scan Again</button><button type="button" onClick={onEnterManually} className="rounded-xl border border-amber-300 bg-white px-3 py-2 text-xs font-semibold text-amber-900">Enter Manually</button></div></div>;
}

function Status({ value }: { value: SyncState }) {
    const labels: Record<SyncState, string> = { online: 'Online', offline: 'Offline', waiting: 'Waiting to Sync', failed: 'Sync Failed', synced: 'Synced' };
    const colors: Record<SyncState, string> = { online: 'bg-emerald-50 text-emerald-700', synced: 'bg-emerald-50 text-emerald-700', offline: 'bg-slate-100 text-slate-600', waiting: 'bg-amber-50 text-amber-700', failed: 'bg-rose-50 text-rose-700' };
    return <span className={`rounded-lg px-2.5 py-1.5 text-xs font-semibold ${colors[value]}`}>{labels[value]}</span>;
}

function webFormat(format: string): string {
    const values: Record<string, string> = { code_128: 'code128', ean_13: 'ean13', ean_8: 'ean8', upc_a: 'upca', upc_e: 'upce', qr_code: 'qrcode', data_matrix: 'data_matrix' };
    return values[format.toLowerCase()] ?? 'code128';
}

function feedback(success: boolean) {
    navigator.vibrate?.(success ? 80 : [80, 60, 80]);
    try {
        const context = new AudioContext();
        const oscillator = context.createOscillator();
        const gain = context.createGain();
        oscillator.frequency.value = success ? 880 : 240;
        gain.gain.value = 0.04;
        oscillator.connect(gain).connect(context.destination);
        oscillator.start();
        oscillator.stop(context.currentTime + (success ? 0.08 : 0.16));
    } catch { /* Sound feedback is best-effort. */ }
}
