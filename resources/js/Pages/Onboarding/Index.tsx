import ApplicationLogo from '@/Components/ApplicationLogo';
import InputError from '@/Components/InputError';
import PrimaryButton from '@/Components/PrimaryButton';
import { PageProps } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { FormEvent, ReactNode, useEffect, useState } from 'react';

interface LocationData {
    name: string;
    type: string;
    address?: string | null;
    city?: string | null;
    state?: string | null;
    country: string;
    phone?: string | null;
    allows_pickup: boolean;
    is_shipping_origin: boolean;
    is_default_pos: boolean;
}

interface BusinessData {
    id: number;
    name: string;
    business_type?: string | null;
    category?: string | null;
    country: string;
    currency: string;
    email?: string | null;
    phone?: string | null;
    whatsapp?: string | null;
    weekly_order_volume?: string | null;
    staff_count: number;
    location_count: number;
    sells_online: boolean;
    existing_system?: string | null;
    cac_registered: boolean;
    registration_status?: string;
    cac_number?: string | null;
    store_slug?: string | null;
    description?: string | null;
    brand_color: string;
    locations: LocationData[];
}

interface OnboardingCacData {
    choice?: 'registered' | 'unregistered' | 'register_now' | null;
    entityType: string;
    providerMode: 'live' | 'sandbox' | 'development';
    live: boolean;
    lookup?: {
        public_reference: string;
        status: string;
        provider_mode: string;
        message?: string | null;
        details: Record<string, string | null>;
        expires_at: string;
    } | null;
}

interface BusinessPreset { label: string; categories: string[]; units: string[]; hospitality: boolean }

export default function Onboarding({ business, step, storeDomain, presets, onboardingCac }: { business: BusinessData | null; step: string; storeDomain: string; presets: Record<string, BusinessPreset>; onboardingCac: OnboardingCacData }) {
    const page = usePage<PageProps>();
    const steps = onboardingCac.choice === 'registered'
        ? [{ key: 'cac_status', label: 'CAC status' }, { key: 'operations', label: 'Operations' }, { key: 'store', label: 'Your store' }]
        : [{ key: 'cac_status', label: 'CAC status' }, { key: 'business', label: 'Business' }, { key: 'location', label: 'Location' }, { key: 'operations', label: 'Operations' }, { key: 'store', label: 'Your store' }];
    const stepFromServer = Math.max(0, steps.findIndex((item) => item.key === step));
    const [activeStep, setActiveStep] = useState(stepFromServer);

    useEffect(() => setActiveStep(stepFromServer), [stepFromServer]);

    return (
        <div className="min-h-screen bg-[#FFF8F3]">
            <Head title="Set up your business" />
            <header className="border-b border-slate-200/80 bg-white">
                <div className="mx-auto flex h-20 max-w-6xl items-center justify-between px-5 sm:px-8">
                    <Link href="/" className="flex items-center gap-3 text-xl font-semibold tracking-tight text-[#040B26]">
                        <ApplicationLogo className="h-10 w-10 object-contain" />
                        Kobiza
                    </Link>
                    <div className="flex items-center gap-3 text-sm text-slate-500">
                        <span className="hidden sm:inline">Signed in as</span>
                        <span className="font-medium text-slate-800">{page.props.auth.user.name}</span>
                    </div>
                </div>
            </header>

            <main className="mx-auto max-w-6xl px-5 py-10 sm:px-8 sm:py-14">
                <div className="grid gap-8 lg:grid-cols-[280px_1fr] lg:gap-12">
                    <aside>
                        <p className="text-sm font-semibold text-[#D94E00]">Workspace setup</p>
                        <h1 className="mt-2 text-3xl font-semibold tracking-[-0.035em] text-[#040B26]">Let’s build your business home.</h1>
                        <p className="mt-3 text-sm leading-6 text-slate-500">You can update everything later. We’ll use these details to prepare your dashboard, store, and POS.</p>

                        <div className="mt-8 space-y-2">
                            {steps.map((item, index) => {
                                const complete = index < activeStep || index < stepFromServer;
                                const current = index === activeStep;

                                return (
                                    <button key={item.key} type="button" disabled={index > stepFromServer} onClick={() => setActiveStep(index)} className={`flex w-full items-center gap-3 rounded-xl px-3 py-3 text-left text-sm font-medium transition ${current ? 'bg-white text-[#28233f] shadow-sm ring-1 ring-slate-200' : complete ? 'text-slate-700' : 'text-slate-400'}`}>
                                        <span className={`flex h-7 w-7 items-center justify-center rounded-full text-xs ${complete ? 'bg-emerald-100 text-emerald-700' : current ? 'bg-[#FE6207] text-white' : 'bg-slate-200 text-slate-500'}`}>
                                            {complete ? '✓' : index + 1}
                                        </span>
                                        {item.label}
                                    </button>
                                );
                            })}
                        </div>

                        <div className="mt-8 rounded-2xl bg-[#FFF1E8] p-4 text-sm leading-6 text-[#9D3B00]">
                            <span className="font-semibold">Your progress is saved.</span><br />You can leave and continue later.
                        </div>
                    </aside>

                    <section className="rounded-3xl border border-slate-200/80 bg-white p-6 shadow-[0_20px_60px_rgba(30,32,60,0.06)] sm:p-9">
                        {page.props.flash.success && <div className="mb-6 rounded-xl bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700">{page.props.flash.success}</div>}
                        {steps[activeStep]?.key === 'cac_status' && <CacStatusStep data={onboardingCac} />}
                        {steps[activeStep]?.key === 'business' && <BusinessStep business={business} presets={presets} onNext={() => setActiveStep(activeStep + 1)} />}
                        {steps[activeStep]?.key === 'location' && <LocationStep business={business} onBack={() => setActiveStep(activeStep - 1)} onNext={() => setActiveStep(activeStep + 1)} />}
                        {steps[activeStep]?.key === 'operations' && <OperationsStep business={business} onBack={() => setActiveStep(activeStep - 1)} onNext={() => setActiveStep(activeStep + 1)} />}
                        {steps[activeStep]?.key === 'store' && <StoreStep business={business} storeDomain={storeDomain} onBack={() => setActiveStep(activeStep - 1)} />}
                    </section>
                </div>
            </main>
        </div>
    );
}

function CacStatusStep({ data }: { data: OnboardingCacData }) {
    const decision = useForm({
        decision: data.choice ?? '',
        entity_type: data.entityType || 'business_name',
    });
    const lookup = useForm({
        entity_type: data.entityType || 'business_name',
        registration_number: '',
        consent: false,
    });
    const choices = [
        ['registered', 'Yes, my business is registered', 'Find your CAC record and let Kobiza fill the official details.'],
        ['unregistered', 'No, continue without registration', 'Use your store, basic POS, invoices, customers and inventory now.'],
        ['register_now', 'No, register my business now', 'Create this Kobiza workspace and begin CAC Business Name registration.'],
    ] as const;

    return (
        <div>
            <div className="mb-6">
                <p className="text-xs font-semibold uppercase tracking-[0.14em] text-[#D94E00]">Business identity</p>
                <h2 className="mt-1 text-2xl font-semibold tracking-[-0.025em] text-[#040B26]">Is your business registered with CAC?</h2>
                <p className="mt-2 max-w-2xl text-sm leading-6 text-slate-500">Choose the answer that applies today. An unregistered business can start selling and register later without losing its data.</p>
            </div>

            <form onSubmit={(event) => { event.preventDefault(); decision.post(route('onboarding.cac.decision'), { preserveScroll: true }); }} className="space-y-3">
                <div className="grid gap-3">
                    {choices.map(([value, title, description]) => (
                        <button key={value} type="button" onClick={() => decision.setData('decision', value)} className={`flex items-start gap-3 rounded-2xl border p-4 text-left transition ${decision.data.decision === value ? 'border-[#FE6207] bg-[#FFF8F3] ring-2 ring-[#FE6207]/10' : 'border-slate-200 hover:border-orange-200'}`}>
                            <span className={`mt-0.5 grid h-5 w-5 shrink-0 place-items-center rounded-full border ${decision.data.decision === value ? 'border-[#FE6207]' : 'border-slate-300'}`}>{decision.data.decision === value && <span className="h-2.5 w-2.5 rounded-full bg-[#FE6207]" />}</span>
                            <span><b className="block text-sm text-[#040B26]">{title}</b><small className="mt-1 block text-xs leading-5 text-slate-500">{description}</small></span>
                        </button>
                    ))}
                </div>
                {(decision.data.decision === 'registered' || decision.data.decision === 'register_now') && <Field label="Entity type" error={decision.errors.entity_type} wide><Select value={decision.data.entity_type} onChange={(value) => decision.setData('entity_type', value)} options={decision.data.decision === 'register_now' ? [['business_name', 'Business Name']] : [['business_name', 'Business Name (BN)'], ['company', 'Company (RC)']]} /></Field>}
                {decision.data.decision === 'register_now' && <p className="rounded-xl bg-blue-50 px-3 py-2 text-xs leading-5 text-blue-700">Business Name registration is available now. LLC, LP and LLP registration remain disabled.</p>}
                <InputError message={decision.errors.decision} />
                <div className="flex justify-end"><PrimaryButton disabled={!decision.data.decision || decision.processing}>{decision.data.decision === 'register_now' ? 'Create workspace and register' : 'Continue'}</PrimaryButton></div>
            </form>

            {data.choice === 'registered' && <div className="mt-6 border-t border-slate-200 pt-6">
                <div className={`mb-4 rounded-xl px-3 py-2 text-xs leading-5 ${data.live ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-800'}`}>
                    {data.live ? 'Live CAC VAS connection. Kobiza sends this request securely from the backend.' : 'Sandbox preview. Results are simulated and are not live CAC records or CAC verification.'}
                </div>
                <form onSubmit={(event) => { event.preventDefault(); lookup.post(route('onboarding.cac.lookup'), { preserveScroll: true }); }} className="grid gap-4 sm:grid-cols-2">
                    <Field label="Entity type" error={lookup.errors.entity_type}><Select value={lookup.data.entity_type} onChange={(value) => lookup.setData('entity_type', value)} options={[['business_name', 'Business Name (BN)'], ['company', 'Company (RC)']]} /></Field>
                    <Field label="RC or BN number" error={lookup.errors.registration_number}><Input value={lookup.data.registration_number} onChange={(value) => lookup.setData('registration_number', value.toUpperCase())} placeholder="Enter RC or BN number" /></Field>
                    <label className="sm:col-span-2 flex items-start gap-2 rounded-xl border border-slate-200 p-3 text-xs leading-5 text-slate-600"><input type="checkbox" className="mt-1 rounded border-slate-300 text-[#FE6207] focus:ring-[#FE6207]" checked={lookup.data.consent} onChange={(event) => lookup.setData('consent', event.target.checked)} /><span>I authorise Kobiza to purchase and use this CAC result only to set up this business workspace.</span></label>
                    <InputError message={lookup.errors.consent} />
                    <div className="sm:col-span-2 flex justify-end"><PrimaryButton disabled={lookup.processing || !lookup.data.consent}>{lookup.processing ? 'Searching…' : 'Find My Business'}</PrimaryButton></div>
                </form>

                {data.lookup && <section className={`mt-5 rounded-2xl border ${data.lookup.status === 'verified' ? 'border-emerald-200' : 'border-amber-200'}`}>
                    <div className="flex items-center justify-between border-b border-inherit px-4 py-3"><div><h3 className="text-sm font-semibold text-[#040B26]">CAC result review</h3><p className="mt-0.5 text-xs text-slate-500">Review this record before Kobiza creates the workspace.</p></div><span className={`rounded-full px-2.5 py-1 text-[10px] font-semibold uppercase ${data.lookup.provider_mode === 'live' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800'}`}>{data.lookup.provider_mode}</span></div>
                    <div className="grid gap-x-5 gap-y-3 p-4 sm:grid-cols-2">
                        <ReviewFact label="Registered name" value={data.lookup.details.registered_name} />
                        <ReviewFact label="Registration number" value={data.lookup.details.registration_number} />
                        <ReviewFact label="Entity type" value={data.lookup.details.entity_type} />
                        <ReviewFact label="Business status" value={data.lookup.details.status} />
                        <ReviewFact label="Registration date" value={data.lookup.details.registration_date} />
                        <ReviewFact label="Registered address" value={data.lookup.details.registered_address} />
                    </div>
                    {data.lookup.status === 'verified' && <div className="flex flex-wrap items-center justify-between gap-3 border-t border-inherit px-4 py-3"><p className="text-xs text-slate-500">Kobiza will create the business, default store and main location from this record.</p><button type="button" onClick={() => router.post(route('onboarding.cac.confirm', data.lookup!.public_reference))} className="rounded-xl bg-[#FE6207] px-4 py-2.5 text-sm font-semibold text-white">{data.lookup.provider_mode === 'live' ? 'Confirm CAC record' : 'Use sandbox result for demo'}</button></div>}
                </section>}
            </div>}
        </div>
    );
}

function ReviewFact({ label, value }: { label: string; value?: string | null }) {
    return <div><p className="text-[10px] font-semibold uppercase tracking-wide text-slate-400">{label}</p><p className="mt-1 text-sm font-medium text-slate-700">{value || 'Not returned'}</p></div>;
}

function BusinessStep({ business, presets, onNext }: { business: BusinessData | null; presets: Record<string, BusinessPreset>; onNext: () => void }) {
    const form = useForm({
        name: business?.name ?? '',
        business_type: business?.business_type ?? 'retail',
        category: business?.category ?? '',
        country: business?.country ?? 'NG',
        currency: business?.currency ?? 'NGN',
        email: business?.email ?? '',
        phone: business?.phone ?? '',
        whatsapp: business?.whatsapp ?? '',
    });

    const selectPreset = (value: string) => {
        const preset = presets[value];
        form.setData({ ...form.data, business_type: value, category: preset?.label || form.data.category });
    };
    const preset = presets[form.data.business_type];

    return (
        <StepForm title="Tell us about your business" description="These details identify your Kobiza workspace and appear on customer documents." onSubmit={(event) => { event.preventDefault(); form.post(route('onboarding.business'), { preserveScroll: true, onSuccess: onNext }); }}>
            <Field label="Business name" error={form.errors.name} wide><Input value={form.data.name} onChange={(value) => form.setData('name', value)} placeholder="e.g. Oprah Wellness" /></Field>
            <Field label="Business type" error={form.errors.business_type}><Select value={form.data.business_type} onChange={selectPreset} options={Object.entries(presets).map(([value, item]) => [value, item.label])} /></Field>
            <Field label="Business category" error={form.errors.category}><Input value={form.data.category} onChange={(value) => form.setData('category', value)} placeholder="Fashion, consulting, food…" /></Field>
            {preset && <div className="sm:col-span-2 rounded-2xl border border-orange-100 bg-[#FFF8F3] p-4"><div className="flex flex-wrap items-center gap-2"><span className="text-xs font-semibold uppercase tracking-wide text-[#D94E00]">Suggested categories</span>{preset.categories.map((category) => <button key={category} type="button" onClick={() => form.setData('category', category)} className="rounded-full border border-orange-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-600">{category}</button>)}</div>{preset.hospitality && <p className="mt-3 text-xs leading-5 text-slate-500">Hospitality Mode, menu categories, preparation stations and a starter service point will be prepared automatically.</p>}</div>}
            <Field label="Country" error={form.errors.country}><Select value={form.data.country} onChange={(value) => form.setData('country', value)} options={[['NG', 'Nigeria'], ['GH', 'Ghana'], ['KE', 'Kenya'], ['ZA', 'South Africa'], ['GB', 'United Kingdom'], ['US', 'United States']]} /></Field>
            <Field label="Currency" error={form.errors.currency}><Select value={form.data.currency} onChange={(value) => form.setData('currency', value)} options={[['NGN', 'Nigerian naira (NGN)'], ['GHS', 'Ghanaian cedi (GHS)'], ['KES', 'Kenyan shilling (KES)'], ['ZAR', 'South African rand (ZAR)'], ['GBP', 'British pound (GBP)'], ['USD', 'US dollar (USD)']]} /></Field>
            <Field label="Business phone" error={form.errors.phone}><Input type="tel" value={form.data.phone} onChange={(value) => form.setData('phone', value)} /></Field>
            <Field label="WhatsApp number" error={form.errors.whatsapp}><Input type="tel" value={form.data.whatsapp} onChange={(value) => form.setData('whatsapp', value)} placeholder="Optional" /></Field>
            <Field label="Business email" error={form.errors.email} wide><Input type="email" value={form.data.email} onChange={(value) => form.setData('email', value)} placeholder="hello@yourbusiness.com" /></Field>
            <Actions processing={form.processing} nextLabel="Save and continue" />
        </StepForm>
    );
}

function LocationStep({ business, onBack, onNext }: { business: BusinessData | null; onBack: () => void; onNext: () => void }) {
    const location = business?.locations?.[0];
    const form = useForm({
        name: location?.name ?? 'Main location',
        type: location?.type ?? 'shop',
        address: location?.address ?? '',
        city: location?.city ?? '',
        state: location?.state ?? '',
        country: location?.country ?? business?.country ?? 'NG',
        phone: location?.phone ?? business?.phone ?? '',
        allows_pickup: location?.allows_pickup ?? true,
        is_shipping_origin: location?.is_shipping_origin ?? true,
        is_default_pos: location?.is_default_pos ?? true,
    });

    return (
        <StepForm title="Set up your first location" description="A location can be a shop, office, warehouse, home business, or online operation." onSubmit={(event) => { event.preventDefault(); form.post(route('onboarding.location'), { preserveScroll: true, onSuccess: onNext }); }}>
            <Field label="Location name" error={form.errors.name}><Input value={form.data.name} onChange={(value) => form.setData('name', value)} /></Field>
            <Field label="Location type" error={form.errors.type}><Select value={form.data.type} onChange={(value) => form.setData('type', value)} options={[['shop', 'Shop'], ['office', 'Office'], ['warehouse', 'Warehouse'], ['home', 'Home business'], ['online', 'Online only']]} /></Field>
            <Field label="Address" error={form.errors.address} wide><Input value={form.data.address} onChange={(value) => form.setData('address', value)} placeholder="Street and building" /></Field>
            <Field label="City" error={form.errors.city}><Input value={form.data.city} onChange={(value) => form.setData('city', value)} /></Field>
            <Field label="State / region" error={form.errors.state}><Input value={form.data.state} onChange={(value) => form.setData('state', value)} /></Field>
            <Field label="Country" error={form.errors.country}><Input value={form.data.country} onChange={(value) => form.setData('country', value.toUpperCase())} maxLength={2} /></Field>
            <Field label="Location phone" error={form.errors.phone}><Input value={form.data.phone} onChange={(value) => form.setData('phone', value)} /></Field>
            <div className="sm:col-span-2 space-y-3 rounded-2xl border border-slate-200 bg-slate-50 p-4">
                <Toggle label="Allow customer pickup" checked={form.data.allows_pickup} onChange={(value) => form.setData('allows_pickup', value)} />
                <Toggle label="Use as shipping origin" checked={form.data.is_shipping_origin} onChange={(value) => form.setData('is_shipping_origin', value)} />
                <Toggle label="Use as default POS location" checked={form.data.is_default_pos} onChange={(value) => form.setData('is_default_pos', value)} />
            </div>
            <Actions processing={form.processing} onBack={onBack} nextLabel="Save and continue" />
        </StepForm>
    );
}

function OperationsStep({ business, onBack, onNext }: { business: BusinessData | null; onBack: () => void; onNext: () => void }) {
    const form = useForm({
        weekly_order_volume: business?.weekly_order_volume ?? '0-10',
        staff_count: business?.staff_count ?? 1,
        location_count: business?.location_count ?? 1,
        sells_online: business?.sells_online ?? false,
        existing_system: business?.existing_system ?? '',
    });

    return (
        <StepForm title="How does your business operate?" description="We’ll use this to tailor your workspace without locking you into a plan." onSubmit={(event) => { event.preventDefault(); form.post(route('onboarding.operations'), { preserveScroll: true, onSuccess: onNext }); }}>
            <Field label="Weekly order volume" error={form.errors.weekly_order_volume}><Select value={form.data.weekly_order_volume} onChange={(value) => form.setData('weekly_order_volume', value)} options={[['0-10', '0–10 orders'], ['11-50', '11–50 orders'], ['51-200', '51–200 orders'], ['201+', 'More than 200']]} /></Field>
            <Field label="Number of staff" error={form.errors.staff_count}><Input type="number" min={1} value={String(form.data.staff_count)} onChange={(value) => form.setData('staff_count', Number(value))} /></Field>
            <Field label="Number of locations" error={form.errors.location_count}><Input type="number" min={1} value={String(form.data.location_count)} onChange={(value) => form.setData('location_count', Number(value))} /></Field>
            <Field label="Current system" error={form.errors.existing_system}><Input value={form.data.existing_system} onChange={(value) => form.setData('existing_system', value)} placeholder="Optional" /></Field>
            <div className="sm:col-span-2 grid gap-3 sm:grid-cols-2">
                <ChoiceCard title="I already sell online" description="Website, social media, or marketplace" checked={form.data.sells_online} onChange={(value) => form.setData('sells_online', value)} />
                <div className="rounded-2xl border border-slate-200 bg-slate-50 p-4"><p className="text-sm font-semibold text-slate-700">CAC status</p><p className="mt-1 text-xs leading-5 text-slate-500">{business?.registration_status === 'registered' ? 'CAC record verified and connected.' : business?.registration_status === 'sandbox' ? 'Sandbox record used for this local demonstration.' : 'Unregistered Business — you can register later from the dashboard.'}</p></div>
            </div>
            <Actions processing={form.processing} onBack={onBack} nextLabel="Save and continue" />
        </StepForm>
    );
}

function StoreStep({ business, storeDomain, onBack }: { business: BusinessData | null; storeDomain: string; onBack: () => void }) {
    const form = useForm<{ store_slug: string; description: string; brand_color: string; logo: File | null; cover: File | null }>({
        store_slug: business?.store_slug ?? business?.name?.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/(^-|-$)/g, '') ?? '',
        description: business?.description ?? '',
        brand_color: business?.brand_color ?? '#FE6207',
        logo: null,
        cover: null,
    });

    return (
        <StepForm title="Claim your online store" description="Choose a memorable address and add the first pieces of your brand." onSubmit={(event) => { event.preventDefault(); form.post(route('onboarding.store'), { forceFormData: true }); }}>
            <Field label="Store address" error={form.errors.store_slug} wide>
                <div className="mt-2 flex overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm focus-within:border-[#FE6207] focus-within:ring-2 focus-within:ring-[#FE6207]/20">
                    <input value={form.data.store_slug} onChange={(event) => form.setData('store_slug', event.target.value.toLowerCase().replace(/[^a-z0-9-]/g, ''))} className="min-w-0 flex-1 border-0 px-3.5 py-3 text-sm focus:ring-0" placeholder="your-business" />
                    <span className="flex items-center border-l border-slate-200 bg-slate-50 px-3 text-sm text-slate-500">.{storeDomain}</span>
                </div>
            </Field>
            <Field label="Short store description" error={form.errors.description} wide>
                <textarea value={form.data.description} onChange={(event) => form.setData('description', event.target.value)} rows={4} className="mt-2 block w-full rounded-xl border-slate-200 px-3.5 py-3 text-sm focus:border-[#FE6207] focus:ring-[#FE6207]/20" placeholder="What do you sell, and what makes your business special?" />
            </Field>
            <Field label="Brand colour" error={form.errors.brand_color}>
                <div className="mt-2 flex items-center gap-3 rounded-xl border border-slate-200 p-2">
                    <input type="color" value={form.data.brand_color} onChange={(event) => form.setData('brand_color', event.target.value)} className="h-10 w-12 cursor-pointer rounded-lg border-0 bg-transparent p-0" />
                    <span className="text-sm font-medium uppercase text-slate-600">{form.data.brand_color}</span>
                </div>
            </Field>
            <Field label="Business logo" error={form.errors.logo}>
                <input type="file" accept="image/*" onChange={(event) => form.setData('logo', event.target.files?.[0] ?? null)} className="mt-2 block w-full text-sm text-slate-500 file:mr-3 file:rounded-lg file:border-0 file:bg-[#FFF1E8] file:px-3 file:py-2 file:font-medium file:text-[#D94E00]" />
            </Field>
            <Field label="Store cover image" error={form.errors.cover} wide>
                <input type="file" accept="image/*" onChange={(event) => form.setData('cover', event.target.files?.[0] ?? null)} className="mt-2 block w-full text-sm text-slate-500 file:mr-3 file:rounded-lg file:border-0 file:bg-[#FFF1E8] file:px-3 file:py-2 file:font-medium file:text-[#D94E00]" />
            </Field>
            <div className="sm:col-span-2 rounded-2xl bg-[#040B26] p-5 text-white">
                <p className="text-xs font-semibold uppercase tracking-[0.15em] text-[#FE851D]">Your free Kobiza URL</p>
                <p className="mt-2 truncate text-lg font-semibold">{form.data.store_slug || 'your-business'}.{storeDomain}</p>
            </div>
            <Actions processing={form.processing} onBack={onBack} nextLabel="Finish setup" />
        </StepForm>
    );
}

function StepForm({ title, description, onSubmit, children }: { title: string; description: string; onSubmit: (event: FormEvent<HTMLFormElement>) => void; children: ReactNode }) {
    return (
        <form onSubmit={onSubmit}>
            <div className="mb-8">
                <h2 className="text-2xl font-semibold tracking-[-0.025em] text-[#040B26]">{title}</h2>
                <p className="mt-2 max-w-2xl text-sm leading-6 text-slate-500">{description}</p>
            </div>
            <div className="grid gap-5 sm:grid-cols-2">{children}</div>
        </form>
    );
}

function Field({ label, error, wide = false, children }: { label: string; error?: string; wide?: boolean; children: ReactNode }) {
    return <label className={wide ? 'sm:col-span-2' : ''}><span className="text-sm font-medium text-slate-700">{label}</span>{children}<InputError message={error} className="mt-1.5" /></label>;
}

function Input({ value, onChange, type = 'text', placeholder, min, maxLength }: { value: string; onChange: (value: string) => void; type?: string; placeholder?: string; min?: number; maxLength?: number }) {
    return <input type={type} value={value} min={min} maxLength={maxLength} onChange={(event) => onChange(event.target.value)} placeholder={placeholder} className="mt-2 block w-full rounded-xl border-slate-200 px-3.5 py-3 text-sm shadow-sm placeholder:text-slate-400 focus:border-[#FE6207] focus:ring-[#FE6207]/20" />;
}

function Select({ value, onChange, options }: { value: string; onChange: (value: string) => void; options: [string, string][] }) {
    return <select value={value} onChange={(event) => onChange(event.target.value)} className="mt-2 block w-full rounded-xl border-slate-200 px-3.5 py-3 text-sm shadow-sm focus:border-[#FE6207] focus:ring-[#FE6207]/20">{options.map(([optionValue, label]) => <option key={optionValue} value={optionValue}>{label}</option>)}</select>;
}

function Toggle({ label, checked, onChange }: { label: string; checked: boolean; onChange: (value: boolean) => void }) {
    return <label className="flex cursor-pointer items-center justify-between gap-4"><span className="text-sm font-medium text-slate-700">{label}</span><input type="checkbox" checked={checked} onChange={(event) => onChange(event.target.checked)} className="h-5 w-5 rounded border-slate-300 text-[#FE6207] focus:ring-[#FE6207]" /></label>;
}

function ChoiceCard({ title, description, checked, onChange }: { title: string; description: string; checked: boolean; onChange: (value: boolean) => void }) {
    return <label className={`cursor-pointer rounded-2xl border p-4 transition ${checked ? 'border-[#FE6207] bg-[#FFF8F3]' : 'border-slate-200 hover:border-slate-300'}`}><div className="flex items-start gap-3"><input type="checkbox" checked={checked} onChange={(event) => onChange(event.target.checked)} className="mt-0.5 h-5 w-5 rounded border-slate-300 text-[#FE6207] focus:ring-[#FE6207]" /><div><p className="text-sm font-semibold text-slate-800">{title}</p><p className="mt-1 text-xs leading-5 text-slate-500">{description}</p></div></div></label>;
}

function Actions({ processing, onBack, nextLabel }: { processing: boolean; onBack?: () => void; nextLabel: string }) {
    return (
        <div className="mt-3 flex items-center justify-between border-t border-slate-100 pt-6 sm:col-span-2">
            {onBack ? <button type="button" onClick={onBack} className="rounded-xl px-4 py-3 text-sm font-semibold text-slate-600 hover:bg-slate-50">Back</button> : <span />}
            <PrimaryButton disabled={processing}>{processing ? 'Saving…' : nextLabel}<span className="ml-2">→</span></PrimaryButton>
        </div>
    );
}
