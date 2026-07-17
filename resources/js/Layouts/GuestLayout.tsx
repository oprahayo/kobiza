import ApplicationLogo from '@/Components/ApplicationLogo';
import { Link } from '@inertiajs/react';
import { PropsWithChildren } from 'react';

export default function Guest({ children }: PropsWithChildren) {
    return (
        <div className="min-h-screen bg-[#FFF8F3] px-4 py-8 sm:px-6 lg:grid lg:grid-cols-[1.05fr_0.95fr] lg:p-0">
            <div className="hidden overflow-hidden bg-[#040B26] p-12 text-white lg:flex lg:flex-col lg:justify-between">
                <Link href="/" className="flex items-center gap-3 text-xl font-semibold tracking-tight">
                    <ApplicationLogo className="h-10 w-10 object-contain" />
                    Kobiza
                </Link>
                <div className="max-w-xl">
                    <div className="mb-8 inline-flex rounded-full border border-white/10 bg-white/5 px-4 py-2 text-sm text-[#FEA56A]">
                        One workspace. Every sale.
                    </div>
                    <h1 className="text-5xl font-semibold leading-[1.08] tracking-[-0.04em]">
                        Run your business from wherever business happens.
                    </h1>
                    <p className="mt-6 max-w-lg text-lg leading-8 text-slate-300">
                        Sell online and in person, keep stock in sync, and give every customer a professional experience.
                    </p>
                </div>
                <p className="text-sm text-slate-500">Built for modern African businesses.</p>
            </div>

            <div className="flex min-h-[calc(100vh-4rem)] items-center justify-center lg:min-h-screen">
                <div className="w-full max-w-[480px]">
                    <Link href="/" className="mb-8 flex items-center justify-center gap-3 text-xl font-semibold text-[#040B26] lg:hidden">
                        <ApplicationLogo className="h-10 w-10 object-contain" />
                        Kobiza
                    </Link>
                    <div className="rounded-3xl border border-slate-200/80 bg-white px-6 py-8 shadow-[0_24px_70px_rgba(30,32,60,0.08)] sm:px-10 sm:py-10">
                        {children}
                    </div>
                </div>
            </div>
        </div>
    );
}
