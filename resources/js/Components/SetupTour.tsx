import { PageProps } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';

export default function SetupTour() {
    const { workspaceSetup } = usePage<PageProps>().props;
    const storageKey = 'kobiza.setupTour';
    const [open, setOpen] = useState(() => typeof window !== 'undefined' && localStorage.getItem(`${storageKey}.active`) === '1');
    const [index, setIndex] = useState(() => typeof window === 'undefined' ? 0 : Number(localStorage.getItem(`${storageKey}.step`) || 0));
    const steps = workspaceSetup.steps || [];
    const step = steps[index];

    useEffect(() => {
        if (!open || !step) return;
        localStorage.setItem(`${storageKey}.step`, String(index));
        localStorage.setItem(`${storageKey}.active`, '1');
        const onTargetPage = window.location.pathname === new URL(step.href, window.location.origin).pathname;
        if (!onTargetPage) { router.visit(step.href, { preserveState: false }); return; }
        const target = document.querySelector<HTMLElement>(`[data-tour="${step.target}"]`) ?? document.querySelector<HTMLElement>('main');
        if (target) { target.scrollIntoView({ behavior: 'smooth', block: 'center' }); target.classList.add('tour-spotlight'); }
        if (step.complete && index < steps.length - 1) { const timer = window.setTimeout(() => setIndex(index + 1), 900); return () => { window.clearTimeout(timer); target?.classList.remove('tour-spotlight'); }; }
        return () => target?.classList.remove('tour-spotlight');
    }, [open, index, step?.complete, step?.href]);

    const start = () => { const first = steps.findIndex((item: any) => !item.complete); setIndex(first >= 0 ? first : 0); setOpen(true); };
    const close = () => { setOpen(false); localStorage.removeItem(`${storageKey}.active`); };
    if (!steps.length) return null;

    return <>
        {route().current('dashboard') && <button onClick={start} className="fixed bottom-24 right-4 z-30 rounded-full border border-orange-200 bg-white px-4 py-2.5 text-xs font-semibold text-[#D94E00] shadow-lg lg:bottom-5">Setup {workspaceSetup.completed}/{workspaceSetup.total}</button>}
        {open && step && <div className="pointer-events-none fixed inset-0 z-[70]"><aside className="pointer-events-auto fixed inset-x-0 bottom-0 rounded-t-3xl bg-white p-5 shadow-2xl lg:inset-x-auto lg:bottom-5 lg:right-5 lg:w-[340px] lg:rounded-2xl">
            <div className="flex items-center justify-between"><span className="text-xs font-semibold uppercase tracking-wide text-[#D94E00]">Setup {index + 1}/{steps.length}</span><button onClick={close} className="text-xs font-semibold text-slate-400">Resume later</button></div>
            <div className="mt-3 flex gap-3"><span className="text-2xl text-[#FE6207]">↑</span><div><h2 className="text-lg font-semibold text-[#040B26]">{step.label}</h2><p className="mt-1 text-sm leading-6 text-slate-500">{step.description}</p>{step.complete && <p className="mt-2 text-xs font-semibold text-emerald-600">✓ Completed — advancing automatically</p>}</div></div>
            <div className="mt-5 flex items-center justify-between border-t border-slate-100 pt-4"><button disabled={index === 0} onClick={() => setIndex(Math.max(0, index - 1))} className="compact-button disabled:opacity-40">Back</button><div className="flex gap-2"><button onClick={close} className="px-3 text-xs font-semibold text-slate-400">Skip</button><button onClick={() => index < steps.length - 1 ? setIndex(index + 1) : close()} className="primary-button">{index < steps.length - 1 ? 'Continue' : 'Finish'}</button></div></div>
        </aside></div>}
    </>;
}
