import { useEffect, useMemo, useRef, useState } from 'react';

export interface SearchOption {
    id: number | string;
    label: string;
    description?: string | null;
}

export default function SearchableSelect({ value, options, placeholder, onChange, onAdd, addLabel = 'Create new' }: { value: string; options: SearchOption[]; placeholder: string; onChange: (value: string) => void; onAdd?: () => void; addLabel?: string }) {
    const selected = options.find((option) => String(option.id) === value);
    const [query, setQuery] = useState(selected?.label ?? '');
    const [open, setOpen] = useState(false);
    const root = useRef<HTMLDivElement>(null);
    useEffect(() => { setQuery(selected?.label ?? ''); }, [selected?.label]);
    useEffect(() => { const close = (event: MouseEvent) => { if (!root.current?.contains(event.target as Node)) setOpen(false); }; document.addEventListener('mousedown', close); return () => document.removeEventListener('mousedown', close); }, []);
    const filtered = useMemo(() => options.filter((option) => `${option.label} ${option.description ?? ''}`.toLowerCase().includes(query.toLowerCase())).slice(0, 30), [options, query]);

    return <div ref={root} className="relative">
        <input value={query} onFocus={() => setOpen(true)} onChange={(event) => { setQuery(event.target.value); setOpen(true); if (!event.target.value) onChange(''); }} className="input" placeholder={placeholder} autoComplete="off" />
        {open && <div className="absolute z-40 mt-2 max-h-64 w-full overflow-y-auto rounded-2xl border border-slate-200 bg-white p-2 shadow-xl">
            {filtered.length ? filtered.map((option) => <button key={option.id} type="button" onClick={() => { onChange(String(option.id)); setQuery(option.label); setOpen(false); }} className="block w-full rounded-xl px-3 py-2.5 text-left hover:bg-[#FFF8F3]"><span className="block text-sm font-semibold text-slate-700">{option.label}</span>{option.description && <span className="mt-0.5 block text-xs text-slate-400">{option.description}</span>}</button>) : <p className="px-3 py-4 text-sm text-slate-500">No matching result.</p>}
            {onAdd && <button type="button" onClick={() => { setOpen(false); onAdd(); }} className="mt-1 w-full rounded-xl bg-[#FFF1E8] px-3 py-2.5 text-left text-sm font-semibold text-[#C84600]">＋ {addLabel}</button>}
        </div>}
    </div>;
}
