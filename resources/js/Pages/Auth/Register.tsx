import Checkbox from '@/Components/Checkbox';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PrimaryButton from '@/Components/PrimaryButton';
import TextInput from '@/Components/TextInput';
import GuestLayout from '@/Layouts/GuestLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

export default function Register() {
    const { data, setData, post, processing, errors, reset } = useForm({
        first_name: '',
        last_name: '',
        email: '',
        phone: '',
        country: 'NG',
        referral_source: '',
        marketing_consent: false,
        terms: false,
        password: '',
        password_confirmation: '',
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('register'), {
            onFinish: () => reset('password', 'password_confirmation'),
        });
    };

    return (
        <GuestLayout>
            <Head title="Create your account" />
            <div className="mb-8">
                <p className="text-sm font-semibold text-[#D94E00]">Start selling with Kobiza</p>
                <h1 className="mt-2 text-3xl font-semibold tracking-[-0.03em] text-[#040B26]">Create your account</h1>
                <p className="mt-2 text-sm leading-6 text-slate-500">Set up your first business workspace in a few minutes.</p>
            </div>

            <form onSubmit={submit} className="space-y-5">
                <div className="grid grid-cols-2 gap-4">
                    <Field label="First name" error={errors.first_name}>
                        <TextInput id="first_name" aria-label="First name" value={data.first_name} className="mt-1.5 block w-full" autoComplete="given-name" isFocused onChange={(e) => setData('first_name', e.target.value)} required />
                    </Field>
                    <Field label="Last name" error={errors.last_name}>
                        <TextInput id="last_name" aria-label="Last name" value={data.last_name} className="mt-1.5 block w-full" autoComplete="family-name" onChange={(e) => setData('last_name', e.target.value)} required />
                    </Field>
                </div>

                <Field label="Work email" error={errors.email}>
                    <TextInput id="email" aria-label="Work email" type="email" value={data.email} className="mt-1.5 block w-full" autoComplete="email" placeholder="you@business.com" onChange={(e) => setData('email', e.target.value)} required />
                </Field>

                <div className="grid grid-cols-[100px_1fr] gap-4">
                    <Field label="Country" error={errors.country}>
                        <select aria-label="Country" value={data.country} onChange={(e) => setData('country', e.target.value)} className="mt-1.5 block w-full rounded-xl border-slate-200 px-3 py-3 text-sm focus:border-[#FE6207] focus:ring-[#FE6207]/20">
                            <option value="NG">NG</option>
                            <option value="GH">GH</option>
                            <option value="KE">KE</option>
                            <option value="ZA">ZA</option>
                            <option value="GB">GB</option>
                            <option value="US">US</option>
                        </select>
                    </Field>
                    <Field label="Phone number" error={errors.phone}>
                        <TextInput id="phone" aria-label="Phone number" type="tel" value={data.phone} className="mt-1.5 block w-full" autoComplete="tel" placeholder="080 0000 0000" onChange={(e) => setData('phone', e.target.value)} required />
                    </Field>
                </div>

                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Password" error={errors.password}>
                        <TextInput id="password" aria-label="Password" type="password" value={data.password} className="mt-1.5 block w-full" autoComplete="new-password" onChange={(e) => setData('password', e.target.value)} required />
                    </Field>
                    <Field label="Confirm password" error={errors.password_confirmation}>
                        <TextInput id="password_confirmation" aria-label="Confirm password" type="password" value={data.password_confirmation} className="mt-1.5 block w-full" autoComplete="new-password" onChange={(e) => setData('password_confirmation', e.target.value)} required />
                    </Field>
                </div>

                <Field label="How did you hear about us?" error={errors.referral_source}>
                    <select aria-label="How did you hear about us?" value={data.referral_source} onChange={(e) => setData('referral_source', e.target.value)} className="mt-1.5 block w-full rounded-xl border-slate-200 px-3.5 py-3 text-sm text-slate-700 focus:border-[#FE6207] focus:ring-[#FE6207]/20">
                        <option value="">Select an option</option>
                        <option value="friend">Friend or colleague</option>
                        <option value="social">Social media</option>
                        <option value="search">Search engine</option>
                        <option value="event">Event or community</option>
                        <option value="other">Other</option>
                    </select>
                </Field>

                <label className="flex items-start gap-3 text-sm leading-5 text-slate-600">
                    <Checkbox checked={data.terms} onChange={(e) => setData('terms', e.target.checked)} className="mt-0.5" />
                    <span>I agree to the <a className="font-medium text-[#D94E00]" href="#">Terms of Service</a> and <a className="font-medium text-[#D94E00]" href="#">Privacy Policy</a>.</span>
                </label>
                <InputError message={errors.terms} />

                <label className="flex items-start gap-3 text-sm leading-5 text-slate-600">
                    <Checkbox checked={data.marketing_consent} onChange={(e) => setData('marketing_consent', e.target.checked)} className="mt-0.5" />
                    <span>Send me useful product updates and business tips.</span>
                </label>

                <PrimaryButton className="w-full" disabled={processing}>{processing ? 'Creating account…' : 'Create account'}</PrimaryButton>

                <p className="text-center text-sm text-slate-500">
                    Already have an account? <Link href={route('login')} className="font-semibold text-[#D94E00] hover:text-[#C84600]">Sign in</Link>
                </p>
            </form>
        </GuestLayout>
    );
}

function Field({ label, error, children }: { label: string; error?: string; children: React.ReactNode }) {
    return (
        <div>
            <InputLabel value={label} className="text-sm font-medium text-slate-700" />
            {children}
            <InputError message={error} className="mt-1.5" />
        </div>
    );
}
