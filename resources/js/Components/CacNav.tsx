import { Link } from '@inertiajs/react';

const items = [
    ['Verify a Business', 'cac.verify'], ['Register a Business', 'cac.applications.index'],
    ['My Applications', 'cac.applications.index'], ['CAC Documents', 'cac.documents.index'],
    ['Verification History', 'cac.verifications.index'], ['Transactions', 'cac.transactions.index'], ['Help', 'cac.help'],
];

export default function CacNav() {
    return <nav className="scrollbar-none -mx-1 mt-4 flex gap-1 overflow-x-auto px-1 pb-1">{items.map(([label, name], index) => <Link key={`${label}-${index}`} href={route(name)} className={`shrink-0 rounded-lg px-3 py-2 text-xs font-semibold ${route().current(name) ? 'bg-[#FE6207] text-white' : 'border border-slate-200 bg-white text-slate-600'}`}>{label}</Link>)}</nav>;
}
