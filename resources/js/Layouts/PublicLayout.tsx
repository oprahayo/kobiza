import ApplicationLogo from '@/Components/ApplicationLogo';
import { Head, Link } from '@inertiajs/react';
import { PropsWithChildren, ReactNode } from 'react';

interface Store {
    public_token?: string; name: string; currency?: string; whatsapp?: string; status?: string;
    announcement?: string; brand_color?: string; address?: string | null; logo_url?: string | null;
    policies?: Record<string,string>; pages?: Array<{title:string;slug:string}>;
    service_point?: {code:string;area?:string;location?:string}|null;
}

export default function PublicLayout({ title, store, cartCount = 0, children, action }: PropsWithChildren<{ title: string; store?: Store | null; cartCount?: number; action?: ReactNode }>) {
    const whatsapp = store?.whatsapp ? `https://wa.me/${store.whatsapp.replace(/\D/g, '')}` : null;
    return <div className="min-h-screen bg-[#FFF8F3] pb-16 sm:pb-0">
        <Head title={title} />
        {store?.announcement && <div className="bg-[#FE6207] px-4 py-2 text-center text-xs font-semibold text-white">{store.announcement}</div>}
        {store?.service_point && <div className="bg-[#040B26] px-4 py-2 text-center text-xs font-semibold text-white">Ordering for {store.service_point.code}{store.service_point.area ? ` · ${store.service_point.area}` : ''}</div>}
        <header className="sticky top-0 z-30 border-b border-slate-200 bg-white/95 backdrop-blur"><div className="mx-auto flex min-h-[64px] max-w-6xl items-center justify-between px-4 py-2 sm:px-6">
            <Link href={store?.public_token ? route('public.store.show', store.public_token) : '/'} className="flex min-w-0 items-center gap-3">{store?.logo_url ? <img src={store.logo_url} alt="" className="h-10 w-10 shrink-0 rounded-xl object-cover"/> : <ApplicationLogo className="h-10 w-10 shrink-0 object-contain" />}<div className="min-w-0"><p className="truncate font-semibold text-[#040B26]">{store?.name || 'Kobiza'}</p>{store && <p className="text-[10px] uppercase tracking-wide text-slate-400">Powered by Kobiza</p>}</div></Link>
            <div className="flex items-center gap-2">{action}{store?.public_token && <><Link href={route('public.orders.track')} className="hidden rounded-xl px-3 py-2.5 text-sm font-semibold text-slate-600 sm:inline-flex">Track order</Link><Link href={route('public.store.cart', store.public_token)} className="rounded-xl bg-[#040B26] px-4 py-2.5 text-sm font-semibold text-white">Cart · {cartCount}</Link></>}</div>
        </div></header>
        <main>{children}</main>
        {store && <footer className="mt-14 border-t border-slate-200 bg-white"><div className="mx-auto grid max-w-6xl gap-7 px-4 py-10 sm:grid-cols-3 sm:px-6"><div><div className="flex items-center gap-2"><ApplicationLogo className="h-9 w-9"/><strong>{store.name}</strong></div><p className="mt-3 text-sm leading-6 text-slate-500">{store.address || 'Online store powered securely by Kobiza.'}</p></div><div><p className="text-sm font-semibold">Store information</p><div className="mt-3 space-y-2 text-sm text-slate-500"><Link href={route('public.orders.track')} className="block">Track an order</Link>{store.pages?.map((page) => <Link key={page.slug} href={route('public.store.pages.show', {token: store.public_token, slug: page.slug})} className="block">{page.title}</Link>)}{whatsapp && <a href={whatsapp} target="_blank" className="block">Chat on WhatsApp</a>}</div></div><div><p className="text-sm font-semibold">Policies</p><div className="mt-3 space-y-2 text-xs leading-5 text-slate-500">{store.policies?.delivery && <p>{store.policies.delivery}</p>}{store.policies?.returns && <p>{store.policies.returns}</p>}</div></div></div><div className="border-t border-slate-100 py-4 text-center text-xs text-slate-400">Secure commerce powered by Kobiza</div></footer>}
        <nav className="fixed inset-x-0 bottom-0 z-40 grid grid-cols-4 border-t border-slate-200 bg-white px-2 pb-[max(.5rem,env(safe-area-inset-bottom))] pt-2 sm:hidden">{store?.public_token ? <><Mobile href={route('public.store.show', store.public_token)} label="Store" icon="⌂"/><Mobile href={`${route('public.store.show', store.public_token)}?search=`} label="Search" icon="⌕"/><Mobile href={route('public.orders.track')} label="Track" icon="◎"/><Mobile href={route('public.store.cart', store.public_token)} label={`Cart ${cartCount}`} icon="▣"/></> : <Mobile href="/" label="Kobiza" icon="K"/>}</nav>
    </div>;
}

function Mobile({ href, label, icon }: { href: string; label: string; icon: string }) {
    return <Link href={href} className="flex min-h-11 flex-col items-center justify-center gap-0.5 text-[10px] font-medium text-slate-500"><span className="text-lg text-[#FE6207]">{icon}</span>{label}</Link>;
}
