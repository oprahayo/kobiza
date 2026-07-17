import { Link } from '@inertiajs/react';

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

export default function Pagination({ links }: { links: PaginationLink[] }) {
    if (links.length <= 3) return null;

    return (
        <nav aria-label="Pagination" className="flex flex-wrap items-center justify-center gap-1 border-t border-slate-100 px-4 py-4">
            {links.map((link, index) => link.url ? (
                <Link
                    key={`${link.label}-${index}`}
                    href={link.url}
                    preserveScroll
                    className={`inline-flex min-h-10 min-w-10 items-center justify-center rounded-xl px-3 text-sm font-semibold transition ${link.active ? 'bg-[#FE6207] text-white' : 'text-slate-600 hover:bg-[#FFF1E8] hover:text-[#C84600]'}`}
                    dangerouslySetInnerHTML={{ __html: link.label }}
                />
            ) : (
                <span key={`${link.label}-${index}`} className="inline-flex min-h-10 min-w-10 items-center justify-center px-3 text-sm text-slate-300" dangerouslySetInnerHTML={{ __html: link.label }} />
            ))}
        </nav>
    );
}
