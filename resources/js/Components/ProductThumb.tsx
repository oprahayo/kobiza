export default function ProductThumb({ src, name, className = 'h-12 w-12' }: { src?: string | null; name: string; className?: string }) {
    return src ? (
        <img src={src} alt="" className={`${className} rounded-xl border border-slate-100 bg-slate-50 object-cover`} />
    ) : (
        <span className={`${className} flex shrink-0 items-center justify-center rounded-xl bg-[#FFF1E8] text-sm font-bold text-[#D94E00]`} aria-hidden="true">
            {name.slice(0, 2).toUpperCase()}
        </span>
    );
}
