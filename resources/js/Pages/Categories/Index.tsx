import InputError from '@/Components/InputError';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

interface Category { id: number; name: string; parent_id?: number | null; preparation_station_id?: number | null; parent?: { id: number; name: string } | null; description?: string | null; position: number; is_active: boolean; products_count: number }

export default function CategoryIndex({ categories: initialCategories, stations }: { categories: Category[]; stations: { id: number; name: string }[] }) {
    const [categories, setCategories] = useState(initialCategories);
    const [editing, setEditing] = useState<Category | null>(null);
    const form = useForm({ name: '', parent_id: '', preparation_station_id: '', description: '', is_active: true });

    const beginEdit = (category: Category) => {
        setEditing(category);
        form.setData({ name: category.name, parent_id: category.parent_id ? String(category.parent_id) : '', preparation_station_id: category.preparation_station_id ? String(category.preparation_station_id) : '', description: category.description ?? '', is_active: category.is_active });
        window.scrollTo({ top: 0, behavior: 'smooth' });
    };
    const reset = () => { setEditing(null); form.reset(); form.clearErrors(); };
    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (editing) form.patch(route('categories.update', editing.id), { preserveScroll: true, onSuccess: reset });
        else form.post(route('categories.store'), { preserveScroll: true, onSuccess: reset });
    };
    const move = (index: number, direction: -1 | 1) => {
        const target = index + direction;
        if (target < 0 || target >= categories.length) return;
        const reordered = [...categories];
        [reordered[index], reordered[target]] = [reordered[target], reordered[index]];
        setCategories(reordered);
        router.post(route('categories.reorder'), { category_ids: reordered.map((item) => item.id) }, { preserveScroll: true });
    };

    return (
        <AuthenticatedLayout>
            <Head title="Product categories" />
            <div className="px-4 py-7 sm:px-6 lg:px-8 lg:py-8">
                <div className="mx-auto max-w-5xl">
                    <div><p className="text-sm font-semibold text-[#D94E00]">Catalogue</p><h1 className="mt-1 text-2xl font-semibold tracking-[-0.03em] text-[#040B26] sm:text-3xl">Product categories</h1><p className="mt-2 text-sm text-slate-500">Keep products easy to browse in your dashboard and online store.</p></div>
                    <div className="mt-7 grid gap-5 lg:grid-cols-[340px_1fr]">
                        <form onSubmit={submit} className="h-fit rounded-3xl border border-slate-200 bg-white p-5 shadow-sm lg:sticky lg:top-24">
                            <div className="flex items-center justify-between"><h2 className="font-semibold text-[#040B26]">{editing ? 'Edit category' : 'New category'}</h2>{editing && <button type="button" onClick={reset} className="text-xs font-semibold text-slate-500">Cancel edit</button>}</div>
                            <label className="mt-5 block"><span className="text-sm font-medium text-slate-700">Category name</span><input value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} className="input mt-2" placeholder="e.g. Fashion" /><InputError message={form.errors.name} className="mt-1" /></label>
                            <label className="mt-4 block"><span className="text-sm font-medium text-slate-700">Parent category</span><select value={form.data.parent_id} onChange={(e) => form.setData('parent_id', e.target.value)} className="input mt-2"><option value="">None — top level</option>{categories.filter((item) => item.id !== editing?.id).map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select><InputError message={form.errors.parent_id} className="mt-1" /></label>
                            {stations.length > 0 && <label className="mt-4 block"><span className="text-sm font-medium text-slate-700">Preparation station</span><select value={form.data.preparation_station_id} onChange={(e) => form.setData('preparation_station_id', e.target.value)} className="input mt-2"><option value="">General / product default</option>{stations.map((station) => <option key={station.id} value={station.id}>{station.name}</option>)}</select><InputError message={form.errors.preparation_station_id} className="mt-1" /></label>}
                            <label className="mt-4 block"><span className="text-sm font-medium text-slate-700">Description</span><textarea rows={3} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} className="input mt-2" placeholder="Optional internal note" /><InputError message={form.errors.description} className="mt-1" /></label>
                            <label className="mt-4 flex items-center justify-between rounded-xl bg-slate-50 p-3"><span className="text-sm font-medium text-slate-700">Active</span><input type="checkbox" checked={form.data.is_active} onChange={(e) => form.setData('is_active', e.target.checked)} className="h-5 w-5 rounded border-slate-300 text-[#FE6207] focus:ring-[#FE6207]" /></label>
                            <button disabled={form.processing} className="mt-5 w-full rounded-xl bg-[#FE6207] px-4 py-3 text-sm font-semibold text-white disabled:opacity-50">{form.processing ? 'Saving…' : editing ? 'Save changes' : 'Create category'}</button>
                        </form>

                        <section className="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
                            <div className="flex items-center justify-between border-b border-slate-100 p-5"><div><h2 className="font-semibold text-[#040B26]">Your categories</h2><p className="mt-1 text-xs text-slate-500">Use the arrows to control storefront order.</p></div><Link href={route('products.index')} className="text-sm font-semibold text-[#D94E00]">View products</Link></div>
                            {categories.length ? <div className="divide-y divide-slate-100">{categories.map((category, index) => <article key={category.id} className="flex items-center gap-3 p-4 sm:p-5"><div className="flex shrink-0 flex-col gap-1"><button type="button" disabled={index === 0} onClick={() => move(index, -1)} className="flex h-7 w-7 items-center justify-center rounded-lg border border-slate-200 text-xs disabled:opacity-30" aria-label={`Move ${category.name} up`}>↑</button><button type="button" disabled={index === categories.length - 1} onClick={() => move(index, 1)} className="flex h-7 w-7 items-center justify-center rounded-lg border border-slate-200 text-xs disabled:opacity-30" aria-label={`Move ${category.name} down`}>↓</button></div><span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-[#FFF1E8] font-bold text-[#D94E00]">{category.name.slice(0, 1).toUpperCase()}</span><div className="min-w-0 flex-1"><div className="flex flex-wrap items-center gap-2"><p className="font-semibold text-slate-800">{category.name}</p><span className={`rounded-md px-1.5 py-0.5 text-[10px] font-semibold ${category.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-400'}`}>{category.is_active ? 'ACTIVE' : 'INACTIVE'}</span></div><p className="mt-1 truncate text-xs text-slate-500">{category.parent ? `Under ${category.parent.name} · ` : ''}{category.products_count} product{category.products_count === 1 ? '' : 's'}</p></div><button type="button" onClick={() => beginEdit(category)} className="rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600">Edit</button></article>)}</div> : <div className="px-6 py-16 text-center"><span className="mx-auto flex h-12 w-12 items-center justify-center rounded-xl bg-[#FFF1E8] text-[#FE6207]">◇</span><p className="mt-4 text-sm text-slate-500">No categories yet. Create your first one.</p></div>}
                        </section>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
