import { Link } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

type SearchItem = { label: string; meta: string; url: string };

export default function GlobalSearch() {
    const [q, setQ] = useState('');
    const [groups, setGroups] = useState<Record<string, SearchItem[]>>({});
    const [open, setOpen] = useState(false);
    const [mobileOpen, setMobileOpen] = useState(false);
    const [loading, setLoading] = useState(false);
    const box = useRef<HTMLDivElement>(null);

    useEffect(() => {
        const close = (event: MouseEvent) => {
            if (!box.current?.contains(event.target as Node)) setOpen(false);
        };
        document.addEventListener('mousedown', close);
        return () => document.removeEventListener('mousedown', close);
    }, []);

    useEffect(() => {
        if (q.trim().length < 2) {
            setGroups({});
            return;
        }

        const id = window.setTimeout(async () => {
            setLoading(true);
            try {
                const response = await fetch(`${route('api.search')}?q=${encodeURIComponent(q)}`, {
                    headers: { Accept: 'application/json' },
                });
                const data = await response.json();
                setGroups(data.groups || {});
                setOpen(true);
            } finally {
                setLoading(false);
            }
        }, 220);

        return () => window.clearTimeout(id);
    }, [q]);

    const reset = () => {
        setOpen(false);
        setMobileOpen(false);
        setQ('');
    };

    const results = (mobile = false) => {
        if (q.trim().length < 2) return <p className="p-5 text-center text-sm text-slate-400">Enter at least two characters.</p>;
        if (!Object.keys(groups).length) return <p className="p-5 text-center text-sm text-slate-400">No matching records.</p>;

        return Object.entries(groups).map(([name, items]) => (
            <div key={`${mobile ? 'mobile' : 'desktop'}-${name}`}>
                <p className="px-2 pb-1 pt-2 text-[10px] font-semibold uppercase tracking-wider text-slate-400">{name}</p>
                {items.map((item) => (
                    <Link
                        key={`${mobile ? 'mobile' : 'desktop'}-${item.url}`}
                        href={item.url}
                        onClick={reset}
                        className="flex items-center justify-between rounded-lg px-2 py-2 hover:bg-slate-50"
                    >
                        <span className="truncate text-sm font-medium">{item.label}</span>
                        <span className="ml-3 truncate text-xs text-slate-400">{item.meta}</span>
                    </Link>
                ))}
            </div>
        ));
    };

    return (
        <>
            <div ref={box} className="relative hidden w-full max-w-md lg:block">
                <div className="relative">
                    <span className="pointer-events-none absolute left-3 top-2.5 text-slate-400">⌕</span>
                    <input
                        value={q}
                        onFocus={() => setOpen(true)}
                        onChange={(event) => setQ(event.target.value)}
                        className="h-9 w-full rounded-xl border border-slate-200 bg-slate-50 pl-9 pr-3 text-sm outline-none focus:border-orange-300 focus:bg-white"
                        placeholder="Search products, orders, customers…"
                    />
                    {loading && <span className="absolute right-3 top-2.5 text-xs text-slate-400">…</span>}
                </div>
                {open && q.length >= 2 && (
                    <div className="absolute left-0 right-0 top-11 z-50 max-h-[70vh] overflow-y-auto rounded-2xl border border-slate-200 bg-white p-2 shadow-2xl">
                        {results()}
                    </div>
                )}
            </div>

            <div className="lg:hidden">
                <button
                    type="button"
                    aria-label="Search Kobiza"
                    onClick={() => setMobileOpen(true)}
                    className="grid h-9 w-9 place-items-center rounded-xl border border-slate-200 bg-white text-lg text-slate-600"
                >
                    ⌕
                </button>
                {mobileOpen && (
                    <div className="fixed inset-0 z-[80] bg-white">
                        <div className="flex h-14 items-center gap-2 border-b border-slate-200 px-3">
                            <input
                                autoFocus
                                value={q}
                                onChange={(event) => setQ(event.target.value)}
                                className="h-9 flex-1 rounded-xl border border-slate-200 bg-slate-50 px-3 text-sm outline-none focus:border-orange-300 focus:bg-white"
                                placeholder="Search Kobiza"
                            />
                            <button type="button" onClick={() => setMobileOpen(false)} className="px-2 py-2 text-sm font-semibold text-slate-600">
                                Close
                            </button>
                        </div>
                        <div className="h-[calc(100vh-3.5rem)] overflow-y-auto p-2">
                            {loading ? <p className="p-5 text-center text-sm text-slate-400">Searching…</p> : results(true)}
                        </div>
                    </div>
                )}
            </div>
        </>
    );
}
