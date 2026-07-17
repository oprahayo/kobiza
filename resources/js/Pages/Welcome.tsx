import ApplicationLogo from '@/Components/ApplicationLogo';
import { PageProps } from '@/types';
import { Head, Link } from '@inertiajs/react';

export default function Welcome({ auth }: PageProps) {
    return (
        <div className="min-h-screen overflow-hidden bg-[#FFF8F3] text-[#040B26]">
            <Head title="Sell everywhere. Run everything." />
            <header className="relative z-20 mx-auto flex h-20 max-w-7xl items-center justify-between px-5 sm:px-8">
                <div className="flex items-center gap-3 text-xl font-semibold tracking-tight"><ApplicationLogo className="h-10 w-10 object-contain" />Kobiza</div>
                <nav className="hidden items-center gap-8 text-sm font-medium text-slate-600 md:flex"><a href="#features">Features</a><a href="#channels">How it works</a><a href="#businesses">For businesses</a></nav>
                <div className="flex items-center gap-2">
                    {auth.user ? <Link href={route('dashboard')} className="rounded-xl bg-[#FE6207] px-4 py-2.5 text-sm font-semibold text-white">Dashboard</Link> : <><Link href={route('login')} className="hidden rounded-xl px-4 py-2.5 text-sm font-semibold text-slate-700 sm:inline-flex">Sign in</Link><Link href={route('register')} className="rounded-xl bg-[#FE6207] px-4 py-2.5 text-sm font-semibold text-white shadow-sm">Start for free</Link></>}
                </div>
            </header>

            <main>
                <section className="relative mx-auto grid max-w-7xl items-center gap-12 px-5 pb-20 pt-12 sm:px-8 lg:grid-cols-[1fr_1.05fr] lg:pb-28 lg:pt-20">
                    <div className="relative z-10">
                        <div className="inline-flex items-center gap-2 rounded-full border border-[#FFD9C2] bg-[#FFF1E8] px-4 py-2 text-sm font-semibold text-[#C84600]"><span className="h-2 w-2 rounded-full bg-[#FE6207]" />Built for business in motion</div>
                        <h1 className="mt-7 max-w-2xl text-5xl font-semibold leading-[1.02] tracking-[-0.055em] sm:text-6xl lg:text-7xl">Sell everywhere.<br /><span className="text-[#FE6207]">Run everything.</span></h1>
                        <p className="mt-6 max-w-xl text-lg leading-8 text-slate-600">Kobiza brings your online store, counter sales, invoices, payments, stock, and customers into one simple workspace.</p>
                        <div className="mt-8 flex flex-col gap-3 sm:flex-row"><Link href={route('register')} className="inline-flex items-center justify-center rounded-xl bg-[#FE6207] px-6 py-3.5 text-sm font-semibold text-white shadow-[0_12px_30px_rgba(254,98,7,.24)]">Create your free workspace <span className="ml-2">→</span></Link><a href="#features" className="inline-flex items-center justify-center rounded-xl border border-slate-200 bg-white px-6 py-3.5 text-sm font-semibold text-slate-700">Explore Kobiza</a></div>
                        <p className="mt-5 text-xs font-medium text-slate-400">No card required · Works on phone, tablet, and computer</p>
                    </div>

                    <div className="relative mx-auto w-full max-w-2xl lg:mx-0">
                        <div className="absolute -inset-20 -z-10 rounded-full bg-[#FFD9C2] opacity-70 blur-3xl" />
                        <div className="rotate-[1.5deg] rounded-[28px] border border-slate-200 bg-white p-3 shadow-[0_40px_100px_rgba(41,37,88,.18)]">
                            <div className="overflow-hidden rounded-[20px] bg-[#FFF8F3]">
                                <div className="flex h-12 items-center gap-2 border-b border-slate-200 bg-white px-4"><span className="h-2.5 w-2.5 rounded-full bg-rose-300" /><span className="h-2.5 w-2.5 rounded-full bg-amber-300" /><span className="h-2.5 w-2.5 rounded-full bg-emerald-300" /><span className="ml-4 h-6 flex-1 rounded-lg bg-slate-100" /></div>
                                <div className="grid grid-cols-[90px_1fr] sm:grid-cols-[130px_1fr]">
                                    <div className="min-h-[390px] bg-[#040B26] p-3"><div className="h-7 w-16 rounded-lg bg-[#FE6207]" /><div className="mt-7 space-y-3">{[80,58,70,62,75,52].map((width, index) => <div key={index} className={`h-3 rounded-full ${index === 0 ? 'bg-white/35' : 'bg-white/10'}`} style={{ width: `${width}%` }} />)}</div></div>
                                    <div className="p-4 sm:p-6"><div className="flex justify-between"><div><div className="h-3 w-20 rounded bg-slate-300" /><div className="mt-2 h-5 w-40 rounded bg-[#040B26]" /></div><div className="h-8 w-24 rounded-lg bg-[#FE6207]" /></div><div className="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-3">{['₦0','₦0','0'].map((value, index) => <div key={index} className="rounded-xl border border-slate-200 bg-white p-3"><div className="h-2 w-12 rounded bg-slate-200" /><p className="mt-3 text-lg font-semibold">{value}</p></div>)}</div><div className="mt-4 rounded-2xl border border-slate-200 bg-white p-4"><div className="flex justify-between"><div className="h-3 w-24 rounded bg-slate-300" /><div className="h-3 w-10 rounded bg-[#FFD9C2]" /></div><div className="mt-5 flex h-32 items-end gap-2">{[26,40,31,54,46,70,61,78].map((height, index) => <div key={index} className="flex-1 rounded-t bg-[#FFD9C2]" style={{ height: `${height}%` }} />)}</div></div><div className="mt-4 grid grid-cols-2 gap-3"><div className="h-14 rounded-xl bg-white" /><div className="h-14 rounded-xl bg-white" /></div></div>
                                </div>
                            </div>
                        </div>
                        <div className="absolute -bottom-6 -left-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-xl sm:-left-8"><p className="text-xs font-medium text-slate-400">Store is live</p><p className="mt-1 flex items-center gap-2 text-sm font-semibold"><span className="h-2 w-2 rounded-full bg-emerald-500" /> yourstore.kobiza.shop</p></div>
                    </div>
                </section>

                <section id="features" className="border-y border-slate-200 bg-white py-16"><div className="mx-auto max-w-7xl px-5 sm:px-8"><p className="text-center text-sm font-semibold uppercase tracking-[.16em] text-[#D94E00]">One business, one source of truth</p><div className="mt-10 grid gap-4 md:grid-cols-3">{[
                    ['Sell in person', 'Turn any phone, tablet, or browser-enabled POS device into a fast sales counter.', '↗'],
                    ['Launch your store', 'Publish a beautiful mini-shop, take orders, and collect payments online.', '◇'],
                    ['Stay in control', 'Keep products, stock, customers, invoices, payments, and reports connected.', '◎'],
                ].map(([title, body, icon]) => <div key={title} className="rounded-3xl border border-slate-200 bg-[#FFF8F3] p-7"><span className="flex h-11 w-11 items-center justify-center rounded-2xl bg-[#FFF1E8] text-xl text-[#FE6207]">{icon}</span><h2 className="mt-6 text-xl font-semibold tracking-tight">{title}</h2><p className="mt-3 text-sm leading-6 text-slate-500">{body}</p></div>)}</div></div></section>
            </main>
            <footer className="bg-[#040B26] py-8 text-slate-400"><div className="mx-auto flex max-w-7xl items-center justify-between px-5 text-sm sm:px-8"><div className="flex items-center gap-2 font-semibold text-white"><ApplicationLogo className="h-8 w-8 object-contain" />Kobiza</div><span>Commerce, made simple.</span></div></footer>
        </div>
    );
}
