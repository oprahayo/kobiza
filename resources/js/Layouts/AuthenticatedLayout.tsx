import ApplicationLogo from '@/Components/ApplicationLogo';
import SetupTour from '@/Components/SetupTour';
import GlobalSearch from '@/Components/GlobalSearch';
import NotificationBell from '@/Components/NotificationBell';
import { PageProps } from '@/types';
import { Link, router, usePage } from '@inertiajs/react';
import { PropsWithChildren, ReactNode, useState } from 'react';

const navigation = [
    { label: 'Dashboard', icon: 'home', routeName: 'dashboard' },
    { label: 'Sell with POS', icon: 'sell', routeName: 'pos.index', permission: 'create_orders' },
    { label: 'Orders', icon: 'orders', routeName: 'orders.index', permission: 'create_orders' },
    { label: 'Invoices', icon: 'orders', routeName: 'invoices.index', permission: 'create_invoices' },
    { label: 'Finance', icon: 'finance', routeName: 'finance.index', permission: 'view_finance' },
    { label: 'Payments', icon: 'finance', routeName: 'payments.index', permission: 'record_payments' },
    { label: 'Products', icon: 'products', routeName: 'products.index', permission: 'manage_products' },
    { label: 'Inventory', icon: 'inventory', routeName: 'inventory.index', permission: 'manage_products' },
    { label: 'Categories', icon: 'categories', routeName: 'categories.index', permission: 'manage_products' },
    { label: 'Customers', icon: 'customers', routeName: 'customers.index', permission: 'manage_customers' },
    { label: 'Marketing', icon: 'marketing', routeName: 'marketing.index', permission: 'view_marketing_reports' },
    { label: 'Procurement', icon: 'inventory', routeName: 'procurement.index', permission: 'manage_suppliers' },
    { label: 'QR code centre', icon: 'categories', routeName: 'codes.index', permission: 'manage_products' },
    { label: 'Online store', icon: 'store', routeName: 'store.edit', permission: 'manage_settings' },
    { label: 'Hospitality', icon: 'hospitality', routeName: 'hospitality.index', permission: 'create_orders' },
    { label: 'Needs attention', icon: 'bell', routeName: 'attention.index', permission: 'view_dashboard' },
    { label: 'Reports', icon: 'reports', routeName: 'reports.index', permission: 'view_reports' },
    { label: 'CAC services', icon: 'verify', routeName: 'cac.index', permission: 'use_cac_services' },
];

const lowerNavigation = [
    { label: 'Staff operations', icon: 'team', routeName: 'staff.index', permission: 'view_staff_reports' },
    { label: 'Settings', icon: 'settings', permission: 'manage_settings' },
];

export default function AuthenticatedLayout({ header, children }: PropsWithChildren<{ header?: ReactNode }>) {
    const { auth, flash, notificationSummary } = usePage<PageProps>().props;
    const [businessMenuOpen, setBusinessMenuOpen] = useState(false);
    const [moreOpen, setMoreOpen] = useState(false);
    const business = auth.currentBusiness;

    const switchBusiness = (businessId: number) => {
        setBusinessMenuOpen(false);
        router.post(route('businesses.switch', businessId));
    };

    return (
        <div className="kobiza-merchant min-h-screen bg-[#FFF8F3] lg:pl-[232px]">
            <aside className="fixed inset-y-0 left-0 z-40 hidden w-[232px] flex-col border-r border-slate-200 bg-white lg:flex">
                <div className="flex h-16 items-center px-5">
                    <Link href={route('dashboard')} className="flex items-center gap-3 text-xl font-semibold tracking-tight text-[#040B26]">
                        <ApplicationLogo className="h-10 w-10 object-contain" />
                        Kobiza
                    </Link>
                </div>

                <div className="px-4">
                    <button type="button" onClick={() => setBusinessMenuOpen((open) => !open)} className="flex w-full items-center gap-3 rounded-2xl border border-slate-200 bg-slate-50 p-3 text-left transition hover:border-slate-300">
                        <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-[#FFF1E8] text-sm font-bold text-[#D94E00]">{business?.name?.slice(0, 1).toUpperCase()}</span>
                        <span className="min-w-0 flex-1"><span className="block truncate text-sm font-semibold text-slate-800">{business?.name}</span><span className="block truncate text-xs text-slate-500">{business?.currency} · Owner</span></span>
                        <Icon name="chevron" className="h-4 w-4 text-slate-400" />
                    </button>
                    {businessMenuOpen && (
                        <div className="absolute left-4 right-4 z-50 mt-2 overflow-hidden rounded-2xl border border-slate-200 bg-white p-2 shadow-xl">
                            {auth.businesses.map((item) => <button key={item.id} type="button" onClick={() => switchBusiness(item.id)} className="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left text-sm hover:bg-slate-50"><span className="flex h-7 w-7 items-center justify-center rounded-lg bg-slate-100 text-xs font-semibold">{item.name.slice(0, 1)}</span><span className="min-w-0 flex-1 truncate font-medium text-slate-700">{item.name}</span>{business?.id === item.id && <span className="text-[#FE6207]">✓</span>}</button>)}
                            <Link href={route('onboarding.show', { new: 1 })} className="mt-1 flex items-center gap-3 rounded-xl border-t border-slate-100 px-3 py-3 text-sm font-semibold text-[#D94E00] hover:bg-[#FFF8F3]">＋ Create another business</Link>
                        </div>
                    )}
                </div>

                <nav className="scrollbar-none mt-3 flex-1 space-y-0.5 overflow-y-auto px-3 pb-3">
                    {navigation.filter((item) => !item.permission || auth.permissions.includes(item.permission)).map((item) => <SideNavItem key={item.label} {...item} />)}
                    <div className="my-4 border-t border-slate-100" />
                    {lowerNavigation.filter((item) => !item.permission || auth.permissions.includes(item.permission)).map((item) => <SideNavItem key={item.label} {...item} />)}
                    {auth.user.is_platform_admin && <SideNavItem label="CAC administration" icon="settings" routeName="admin.cac.index" />}
                </nav>

                <div className="border-t border-slate-100 p-4">
                    <Link href={route('profile.edit')} className="flex items-center gap-3 rounded-xl p-2 hover:bg-slate-50">
                        <span className="flex h-9 w-9 items-center justify-center rounded-full bg-[#FFF1E8] text-sm font-semibold text-[#D94E00]">{auth.user.name.slice(0, 1).toUpperCase()}</span>
                        <span className="min-w-0 flex-1"><span className="block truncate text-sm font-semibold text-slate-800">{auth.user.name}</span><span className="block truncate text-xs text-slate-500">{auth.user.email}</span></span>
                    </Link>
                </div>
            </aside>

            <div className="min-h-screen">
                <header className="sticky top-0 z-30 border-b border-slate-200/80 bg-white/95 backdrop-blur">
                    <div className="flex h-[60px] items-center justify-between px-4 sm:px-5 lg:px-6">
                        <Link href={route('dashboard')} className="flex items-center gap-2 text-lg font-semibold text-[#040B26] lg:hidden"><ApplicationLogo className="h-9 w-9 object-contain" />Kobiza</Link>
                        <GlobalSearch />
                        <div className="flex items-center gap-2 sm:gap-3">
                            <a href={business?.public_token ? route('public.store.show', business.public_token) : '#'} target="_blank" rel="noreferrer" className="hidden rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 sm:inline-flex">View store</a>
                            {auth.permissions.includes('create_orders') && <Link href={route('pos.index')} className="hidden items-center gap-2 rounded-xl bg-[#FE6207] px-4 py-2.5 text-sm font-semibold text-white sm:inline-flex"><Icon name="sell" className="h-4 w-4" />Open POS</Link>}
                            <NotificationBell initial={notificationSummary.unread} />
                        </div>
                    </div>
                </header>

                {flash.success && <div className="mx-4 mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700 sm:mx-6 lg:mx-8">{flash.success}</div>}
                {business && !business.cac_registered && <div className="mx-4 mt-3 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-orange-200 bg-[#FFF1E8] px-3 py-2 text-xs text-[#8F3600] sm:mx-6 lg:mx-8"><span><b>{business.registration_status === 'registration_pending' ? 'CAC registration in progress' : 'Unregistered Business'}</b><span className="ml-2 text-[#9D5A32]">Your store, basic POS, invoices, customers and inventory remain available.</span></span><Link href={business.registration_status === 'registration_pending' ? route('cac.applications.index') : route('cac.applications.index')} className="font-semibold text-[#C84600]">{business.registration_status === 'registration_pending' ? 'View application →' : 'Register with CAC →'}</Link></div>}
                {header && <div className="px-4 pt-7 sm:px-6 lg:px-8">{header}</div>}
                <main className="pb-24 lg:pb-6">{children}</main>
            </div>

            <nav className="fixed inset-x-0 bottom-0 z-50 grid grid-cols-5 border-t border-slate-200 bg-white px-2 pb-[max(0.5rem,env(safe-area-inset-bottom))] pt-2 lg:hidden">
                <MobileNav label="Home" icon="home" href={route('dashboard')} active={route().current('dashboard')} />
                {auth.permissions.includes('create_orders') ? <MobileNav label="Orders" icon="orders" href={route('orders.index')} active={route().current('orders.*')} /> : <MobileNav label="Orders" icon="orders" />}
                <div className="flex justify-center">{auth.permissions.includes('create_orders') ? <Link href={route('pos.index')} aria-label="Open POS" className="-mt-7 flex h-14 w-14 items-center justify-center rounded-2xl bg-[#FE6207] text-xl text-white shadow-[0_8px_24px_rgba(254,98,7,0.3)]">⌗</Link> : <button type="button" disabled className="-mt-7 flex h-14 w-14 items-center justify-center rounded-2xl bg-slate-300 text-white">⌗</button>}</div>
                {auth.permissions.includes('manage_products') ? <MobileNav label="Products" icon="products" href={route('products.index')} active={route().current('products.*')} /> : <MobileNav label="Products" icon="products" />}
                <MobileNav label="More" icon="more" active={moreOpen} onClick={() => setMoreOpen(true)} />
            </nav>
            {moreOpen && <div className="fixed inset-0 z-40 bg-[#040B26]/30 lg:hidden" onClick={() => setMoreOpen(false)}><div className="absolute inset-x-0 bottom-[70px] max-h-[72vh] overflow-y-auto rounded-t-3xl bg-white p-4 shadow-2xl" onClick={(event) => event.stopPropagation()}><div className="mb-3 flex items-center justify-between"><h2 className="text-base font-semibold">Kobiza menu</h2><button type="button" onClick={() => setMoreOpen(false)} className="grid h-9 w-9 place-items-center rounded-xl bg-slate-100 text-lg">×</button></div><div className="grid grid-cols-2 gap-2">{[...navigation, ...lowerNavigation].filter((item) => item.routeName && (!item.permission || auth.permissions.includes(item.permission))).map((item) => <Link key={`mobile-${item.label}`} href={route(item.routeName!)} onClick={() => setMoreOpen(false)} className="flex min-h-11 items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm font-semibold text-slate-600"><Icon name={item.icon} className="h-5 w-5 text-[#D94E00]"/>{item.label}</Link>)}{auth.user.is_platform_admin&&<Link href={route('admin.cac.index')} onClick={() => setMoreOpen(false)} className="flex min-h-11 items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm font-semibold text-slate-600"><Icon name="settings" className="h-5 w-5 text-[#D94E00]"/>CAC administration</Link>}</div></div></div>}
            <SetupTour />
        </div>
    );
}

function SideNavItem({ label, icon, routeName }: { label: string; icon: string; routeName?: string; permission?: string }) {
    const active = routeName ? (routeName === 'dashboard' ? route().current('dashboard') : route().current(`${routeName.split('.')[0]}.*`)) : false;
    const className = `flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition ${active ? 'bg-[#FFF1E8] text-[#C84600]' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900'}`;
    return routeName ? <Link href={route(routeName)} className={className}><Icon name={icon} className="h-5 w-5" />{label}</Link> : <button type="button" className={className}><Icon name={icon} className="h-5 w-5" />{label}<span className="ml-auto rounded-md bg-slate-100 px-1.5 py-0.5 text-[9px] font-semibold uppercase text-slate-400">Soon</span></button>;
}

function MobileNav({ label, icon, active = false, href, onClick }: { label: string; icon: string; active?: boolean | null; href?: string; onClick?: () => void }) {
    const className = `flex flex-col items-center gap-1 text-[10px] font-medium ${active ? 'text-[#FE6207]' : 'text-slate-500'}`;
    return href ? <Link href={href} className={className}><Icon name={icon} className="h-5 w-5" />{label}</Link> : <button type="button" onClick={onClick} className={className}><Icon name={icon} className="h-5 w-5" />{label}</button>;
}

function Icon({ name, className }: { name: string; className?: string }) {
    const paths: Record<string, ReactNode> = {
        home: <><path d="M3 10.8 12 3l9 7.8" /><path d="M5 9.5V21h14V9.5M9 21v-7h6v7" /></>,
        sell: <><path d="M4 6h16l-1.5 9h-13L4 6Z" /><path d="M8 19h.01M16 19h.01M3 3h2l1 3" /></>,
        orders: <><path d="M6 3h12v18H6z" /><path d="M9 8h6M9 12h6M9 16h4" /></>,
        products: <><path d="m12 3 8 4.5v9L12 21l-8-4.5v-9L12 3Z" /><path d="m4.5 7.8 7.5 4.3 7.5-4.3M12 12v9" /></>,
        inventory: <><path d="M4 7h16v14H4zM3 3h18v4H3z" /><path d="M9 11h6" /></>,
        categories: <><path d="M4 5h6v6H4zM14 5h6v6h-6zM4 15h6v6H4zM14 15h6v6h-6z" /></>,
        customers: <><path d="M16 21v-2a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v2M9.5 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM17 11a3 3 0 0 0 0-6M19 15a4 4 0 0 1 2 3.5V21" /></>,
        store: <><path d="M4 10v11h16V10M3 10l2-7h14l2 7" /><path d="M3 10a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0M9 21v-6h6v6" /></>,
        finance: <><path d="M3 7h18M5 7v13h14V7M8 11h8M8 15h5" /><path d="m12 3 8 4H4l8-4Z" /></>,
        reports: <><path d="M4 20V10M10 20V4M16 20v-7M22 20H2" /></>,
        marketing: <><path d="M3 11h3l9-5v12l-9-5H3z"/><path d="M6 13v6h4v-4M18 9c1 1 1 5 0 6M21 7c2 2 2 8 0 10"/></>,
        team: <><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2M8.5 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8M19 8v6M22 11h-6" /></>,
        settings: <><circle cx="12" cy="12" r="3" /><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.9l.1.1-2.8 2.8-.1-.1a1.7 1.7 0 0 0-1.9-.3 1.7 1.7 0 0 0-1 1.6v.2h-4V21a1.7 1.7 0 0 0-1-1.6 1.7 1.7 0 0 0-1.9.3l-.1.1L4.2 17l.1-.1a1.7 1.7 0 0 0 .3-1.9A1.7 1.7 0 0 0 3 14H2.8v-4H3a1.7 1.7 0 0 0 1.6-1 1.7 1.7 0 0 0-.3-1.9L4.2 7 7 4.2l.1.1A1.7 1.7 0 0 0 9 4.6a1.7 1.7 0 0 0 1-1.6v-.2h4V3a1.7 1.7 0 0 0 1 1.6 1.7 1.7 0 0 0 1.9-.3l.1-.1L19.8 7l-.1.1a1.7 1.7 0 0 0-.3 1.9 1.7 1.7 0 0 0 1.6 1h.2v4H21a1.7 1.7 0 0 0-1.6 1Z" /></>,
        chevron: <path d="m8 10 4 4 4-4" />,
        location: <><path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0Z" /><circle cx="12" cy="10" r="2.5" /></>,
        bell: <><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4" /></>,
        more: <><circle cx="5" cy="12" r="1" /><circle cx="12" cy="12" r="1" /><circle cx="19" cy="12" r="1" /></>,
        hospitality: <><path d="M4 4h16v5H4zM6 9v11h12V9M9 13h6M9 16h6"/><path d="M2 20h20"/></>,
        verify: <><path d="M12 3 5 6v5c0 4.7 2.8 8 7 10 4.2-2 7-5.3 7-10V6l-7-3Z"/><path d="m9 12 2 2 4-5"/></>,
    };
    return <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" className={className}>{paths[name] ?? paths.home}</svg>;
}
