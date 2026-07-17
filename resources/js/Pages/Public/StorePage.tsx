import PublicLayout from '@/Layouts/PublicLayout';

export default function StorePage({ store, page, cartCount }: any) {
    return <PublicLayout title={page.title} store={store} cartCount={cartCount}>
        <article className="mx-auto max-w-3xl px-4 py-10 sm:px-6 sm:py-14">
            <p className="text-sm font-semibold text-[#D94E00]">Store information</p>
            <h1 className="mt-2 text-3xl font-semibold tracking-[-0.04em] text-[#040B26] sm:text-4xl">{page.title}</h1>
            <div className="mt-7 whitespace-pre-line rounded-3xl border border-slate-200 bg-white p-6 text-sm leading-7 text-slate-600 shadow-sm sm:p-8">{page.content || 'Information will be available soon.'}</div>
        </article>
    </PublicLayout>;
}
