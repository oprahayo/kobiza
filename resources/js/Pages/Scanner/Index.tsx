import ScanEngine from '@/Components/ScanEngine';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { PageProps } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { ResolvedProduct } from '@/scanner/types';

export default function ScannerWorkspace({ mode, locations }: { mode: 'lookup' | 'inventory'; locations: { id: number; name: string }[] }) {
    const { auth } = usePage<PageProps>().props;
    const [locationId, setLocationId] = useState(locations[0]?.id ?? 0);
    const [result, setResult] = useState<ResolvedProduct | null>(null);
    const title = mode === 'inventory' ? 'Scan for stock adjustment' : 'Scan to find a product';

    const resolved = (scan: ResolvedProduct) => {
        setResult(scan);
        if (mode === 'inventory') router.visit(route('inventory.adjust', { product: scan.match.product.id, variant: scan.match.variation?.id ?? undefined, location: locationId }));
        else router.visit(route('products.show', scan.match.product.id));
    };

    return <AuthenticatedLayout><Head title={title} /><div className="px-4 py-7 sm:px-6 lg:px-8 lg:py-8"><div className="mx-auto max-w-3xl"><Link href={mode === 'inventory' ? route('inventory.index') : route('products.index')} className="text-sm font-semibold text-[#D94E00]">← {mode === 'inventory' ? 'Inventory' : 'Products'}</Link><div className="mt-2 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between"><div><h1 className="text-2xl font-semibold tracking-[-0.03em] text-[#040B26] sm:text-3xl">{title}</h1><p className="mt-2 text-sm text-slate-500">Use a camera, USB scanner, Bluetooth scanner, Android POS device, or manual code.</p></div><label className="text-sm font-medium text-slate-700">Location<select value={locationId} onChange={(event) => setLocationId(Number(event.target.value))} className="input mt-1 min-w-48">{locations.map((location) => <option key={location.id} value={location.id}>{location.name}</option>)}</select></label></div><div className="mt-6">{locationId ? <ScanEngine businessId={auth.currentBusiness!.id} locationId={locationId} mode={mode} onResolved={resolved} lastScanned={result ? result.match.variation?.name ?? result.match.product.name : null} /> : <div className="rounded-2xl bg-amber-50 p-4 text-sm text-amber-800">Add an active business location before scanning.</div>}</div></div></div></AuthenticatedLayout>;
}
