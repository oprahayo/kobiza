import { FormEvent, useEffect, useRef, useState } from 'react';
import { WebCameraScanner } from '@/scanner/WebCameraScanner';
import { normaliseScan, ScannerError } from '@/scanner/types';

export default function BarcodeCameraScanner({ onDetected, onClose }: { onDetected: (value: string, format?: string) => void; onClose: () => void }) {
    const video = useRef<HTMLVideoElement>(null);
    const [error, setError] = useState<ScannerError | null>(null);
    const [manual, setManual] = useState('');

    useEffect(() => {
        if (!video.current) return;
        const scanner = new WebCameraScanner(video.current);
        scanner.start((result) => { onDetected(result.barcodeValue, result.barcodeFormat); scanner.stop(); }, setError);
        return () => scanner.stop();
    }, []);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const result = normaliseScan(manual, 'unknown', 'manual');
        if (result.barcodeValue) onDetected(result.barcodeValue, result.barcodeFormat);
    };

    const upload = async (file?: File) => {
        if (!file) return;
        try { const result = await WebCameraScanner.decodeImage(file); onDetected(result.barcodeValue, result.barcodeFormat); }
        catch { setError({ code: 'decode_failed', message: 'No supported barcode was found in that image.' }); }
    };

    return <div className="mt-3 rounded-2xl border border-[#FFD9C2] bg-[#FFF8F3] p-3"><div className="flex items-center justify-between"><p className="text-sm font-semibold text-[#040B26]">Scan barcode</p><button type="button" onClick={onClose} className="text-slate-500">×</button></div>{error ? <div className="mt-3 rounded-xl bg-amber-50 p-3 text-sm text-amber-800"><p>{error.message}</p></div> : <div className="relative mt-3 aspect-video overflow-hidden rounded-xl bg-[#040B26]"><video ref={video} playsInline muted className="h-full w-full object-cover" /><div className="pointer-events-none absolute inset-[18%] rounded-xl border-2 border-[#FE851D]" /></div>}<p className="mt-2 text-xs text-slate-500">Place Code 128, EAN, UPC, QR or Data Matrix inside the frame. Camera access requires permission and HTTPS outside localhost.</p><form onSubmit={submit} className="mt-3 flex gap-2"><input value={manual} onChange={(event) => setManual(event.target.value)} className="input" placeholder="Enter code manually" /><button className="rounded-xl bg-[#040B26] px-3 text-xs font-semibold text-white">Use code</button></form><label className="mt-2 inline-flex cursor-pointer text-xs font-semibold text-[#D94E00]">Upload barcode image<input type="file" accept="image/*" capture="environment" className="sr-only" onChange={(event) => upload(event.target.files?.[0])} /></label></div>;
}
