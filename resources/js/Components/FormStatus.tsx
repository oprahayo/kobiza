export default function FormStatus({ online, saved, error }: { online: boolean; saved: boolean; error?: string }) {
    if (error) return <span className="inline-flex items-center gap-1.5 text-xs font-semibold text-rose-600"><span className="h-2 w-2 rounded-full bg-rose-500" />Could not save draft</span>;
    if (!online) return <span className="inline-flex items-center gap-1.5 text-xs font-semibold text-amber-700"><span className="h-2 w-2 rounded-full bg-amber-500" />Offline — changes kept on this device</span>;
    return <span className="inline-flex items-center gap-1.5 text-xs font-semibold text-emerald-700"><span className="h-2 w-2 rounded-full bg-emerald-500" />{saved ? 'Draft saved on this device' : 'Saving draft…'}</span>;
}
