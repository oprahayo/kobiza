import Pagination from '@/Components/Pagination';
import ProductThumb from '@/Components/ProductThumb';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

interface Product {
    id: number;
    name: string;
    type: string;
    sku?: string | null;
    selling_price: string;
    stock: number;
    category?: { id: number; name: string } | null;
    image_url?: string | null;
    store_visible: boolean;
    has_variations: boolean;
    status: string;
}

interface PaginationData {
    data: Product[];
    from: number | null;
    to: number | null;
    total: number;
    links: { url: string | null; label: string; active: boolean }[];
}

interface Filters { search?: string; category?: string; stock?: string; visibility?: string; status?: string }

export default function ProductIndex({ products, categories, filters, currency, pendingBarcode }: { products: PaginationData; categories: { id: number; name: string }[]; filters: Filters; currency: string; pendingBarcode?: { value: string; format: string } | null }) {
    const [query, setQuery] = useState({
        search: filters.search ?? '',
        category: filters.category ?? '',
        stock: filters.stock ?? '',
        visibility: filters.visibility ?? '',
        status: filters.status ?? '',
    });

    const search = (event: FormEvent) => {
        event.preventDefault();
        router.get(route('products.index'), query, { preserveState: true, replace: true });
    };
    const money = (value: string) => new Intl.NumberFormat('en-NG', { style: 'currency', currency, maximumFractionDigits: 0 }).format(Number(value));
    const clearFilters = () => {
        setQuery({ search: '', category: '', stock: '', visibility: '', status: '' });
        router.get(route('products.index'));
    };

    return (
        <AuthenticatedLayout>
            <Head title="Products" />
            <div className="px-4 py-7 sm:px-6 lg:px-8 lg:py-8">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <p className="text-sm font-semibold text-[#D94E00]">Catalogue</p>
                        <h1 className="mt-1 text-2xl font-semibold tracking-[-0.03em] text-[#040B26] sm:text-3xl">Products & services</h1>
                        <p className="mt-2 text-sm text-slate-500">Manage what you sell, pricing, store visibility, and stock.</p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Link href={route('scan.products')} className="inline-flex min-h-11 items-center justify-center rounded-xl border border-[#FFD9C2] bg-[#FFF8F3] px-4 text-sm font-semibold text-[#C84600]">⌗ Scan product</Link>
                        <Link href={route('products.import')} className="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 bg-white px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50">Import products</Link>
                        <Link href={route('products.create')} className="inline-flex min-h-11 items-center justify-center rounded-xl bg-[#FE6207] px-4 text-sm font-semibold text-white shadow-sm hover:bg-[#E85600]">＋ Add product</Link>
                    </div>
                </div>

                {pendingBarcode && <div className="mt-5 rounded-2xl border border-[#FFD9C2] bg-[#FFF8F3] p-4 text-sm text-[#9A3C06]"><p className="font-semibold">Assign scanned barcode</p><p className="mt-1 break-all">Choose the correct product below. Kobiza will open its form with <strong>{pendingBarcode.value}</strong> filled in.</p></div>}

                <form onSubmit={search} className="mt-7 rounded-2xl border border-slate-200 bg-white p-3 shadow-sm">
                    <div className="grid gap-2 md:grid-cols-[minmax(200px,1.5fr)_repeat(4,minmax(130px,.7fr))_auto]">
                        <input value={query.search} onChange={(e) => setQuery({ ...query, search: e.target.value })} placeholder="Search name, SKU or barcode" className="min-h-11 rounded-xl border-slate-200 text-sm focus:border-[#FE6207] focus:ring-[#FE6207]/20" />
                        <FilterSelect label="All categories" value={query.category} onChange={(value) => setQuery({ ...query, category: value })} options={categories.map((item) => [String(item.id), item.name])} />
                        <FilterSelect label="All stock" value={query.stock} onChange={(value) => setQuery({ ...query, stock: value })} options={[["low", "Low stock"], ["out", "Out of stock"]]} />
                        <FilterSelect label="Any visibility" value={query.visibility} onChange={(value) => setQuery({ ...query, visibility: value })} options={[["visible", "Visible in store"], ["hidden", "Hidden from store"]]} />
                        <FilterSelect label="Any status" value={query.status} onChange={(value) => setQuery({ ...query, status: value })} options={[["active", "Active"], ["draft", "Draft"], ["archived", "Archived"]]} />
                        <button className="min-h-11 rounded-xl bg-[#040B26] px-4 text-sm font-semibold text-white">Filter</button>
                    </div>
                </form>

                <section className="mt-5 overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
                    {products.data.length === 0 ? (
                        <div className="flex flex-col items-center px-6 py-16 text-center">
                            <span className="flex h-14 w-14 items-center justify-center rounded-2xl bg-[#FFF1E8] text-2xl text-[#FE6207]">◇</span>
                            <h2 className="mt-5 text-lg font-semibold text-[#040B26]">No products found</h2>
                            <p className="mt-2 max-w-sm text-sm leading-6 text-slate-500">Add your first product or clear the filters to see the rest of your catalogue.</p>
                            <div className="mt-5 flex gap-2"><button type="button" onClick={clearFilters} className="rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-semibold">Clear filters</button><Link href={route('products.create')} className="rounded-xl bg-[#FE6207] px-4 py-2.5 text-sm font-semibold text-white">Add product</Link></div>
                        </div>
                    ) : (
                        <>
                            <div className="hidden overflow-x-auto md:block">
                                <table className="w-full min-w-[900px] text-left">
                                    <thead className="border-b border-slate-100 bg-slate-50/70 text-xs font-semibold uppercase tracking-wide text-slate-500"><tr><th className="px-5 py-4">Product</th><th className="px-4 py-4">Price</th><th className="px-4 py-4">Stock</th><th className="px-4 py-4">Category</th><th className="px-4 py-4">Store</th><th className="px-4 py-4">Status</th><th className="px-5 py-4 text-right">Actions</th></tr></thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {products.data.map((product) => <ProductRow key={product.id} product={product} money={money} pendingBarcode={pendingBarcode} />)}
                                    </tbody>
                                </table>
                            </div>
                            <div className="divide-y divide-slate-100 md:hidden">
                                {products.data.map((product) => <ProductCard key={product.id} product={product} money={money} pendingBarcode={pendingBarcode} />)}
                            </div>
                            <div className="border-t border-slate-100 px-5 py-3 text-xs text-slate-500">Showing {products.from}–{products.to} of {products.total} products</div>
                            <Pagination links={products.links} />
                        </>
                    )}
                </section>
            </div>
        </AuthenticatedLayout>
    );
}

function ProductRow({ product, money, pendingBarcode }: { product: Product; money: (value: string) => string; pendingBarcode?: { value: string; format: string } | null }) {
    return <tr className="hover:bg-[#FFFCFA]"><td className="px-5 py-4"><div className="flex items-center gap-3"><ProductThumb src={product.image_url} name={product.name} /><div><Link href={route('products.show', product.id)} className="font-semibold text-[#040B26] hover:text-[#D94E00]">{product.name}</Link><p className="mt-1 text-xs text-slate-400">{product.sku || 'No SKU'}{product.has_variations ? ' · Variations' : ''}</p></div></div></td><td className="px-4 py-4 text-sm font-semibold text-slate-700">{money(product.selling_price)}</td><td className="px-4 py-4"><StockBadge stock={product.stock} /></td><td className="px-4 py-4 text-sm text-slate-600">{product.category?.name ?? 'Uncategorised'}</td><td className="px-4 py-4"><span className={`text-xs font-semibold ${product.store_visible ? 'text-emerald-700' : 'text-slate-400'}`}>{product.store_visible ? 'Visible' : 'Hidden'}</span></td><td className="px-4 py-4"><Status value={product.status} /></td><td className="px-5 py-4"><Actions product={product} pendingBarcode={pendingBarcode} /></td></tr>;
}

function ProductCard({ product, money, pendingBarcode }: { product: Product; money: (value: string) => string; pendingBarcode?: { value: string; format: string } | null }) {
    return <article className="p-4"><div className="flex items-start gap-3"><ProductThumb src={product.image_url} name={product.name} className="h-14 w-14" /><div className="min-w-0 flex-1"><Link href={route('products.show', product.id)} className="block truncate font-semibold text-[#040B26]">{product.name}</Link><p className="mt-1 text-sm font-semibold text-slate-700">{money(product.selling_price)}</p><div className="mt-2 flex flex-wrap items-center gap-2"><StockBadge stock={product.stock} /><Status value={product.status} /></div></div></div><div className="mt-4"><Actions product={product} pendingBarcode={pendingBarcode} /></div></article>;
}

function Actions({ product, pendingBarcode }: { product: Product; pendingBarcode?: { value: string; format: string } | null }) {
    if (product.status === 'archived') return <div className="text-right text-xs text-slate-400">History preserved</div>;
    const archive = () => confirm(`Archive ${product.name}? Its stock and history will be preserved.`) && router.delete(route('products.archive', product.id));
    return <div className="flex flex-wrap justify-end gap-1.5">{pendingBarcode && <Link href={route('products.edit', { product: product.id, barcode: pendingBarcode.value, format: pendingBarcode.format })} className="rounded-lg bg-[#FE6207] px-2.5 py-2 text-xs font-semibold text-white">Assign barcode</Link>}<Link href={route('products.show', product.id)} className="rounded-lg border border-slate-200 px-2.5 py-2 text-xs font-semibold text-slate-600">View</Link><Link href={route('products.edit', product.id)} className="rounded-lg border border-slate-200 px-2.5 py-2 text-xs font-semibold text-slate-600">Edit</Link><button type="button" onClick={() => router.post(route('products.duplicate', product.id))} className="rounded-lg border border-slate-200 px-2.5 py-2 text-xs font-semibold text-slate-600">Duplicate</button><button type="button" onClick={() => router.patch(route('products.visibility', product.id))} className="rounded-lg border border-slate-200 px-2.5 py-2 text-xs font-semibold text-slate-600">{product.store_visible ? 'Hide' : 'Show'}</button><button type="button" onClick={archive} className="rounded-lg px-2.5 py-2 text-xs font-semibold text-rose-600">Archive</button></div>;
}

function StockBadge({ stock }: { stock: number }) {
    const style = stock <= 0 ? 'bg-rose-50 text-rose-700' : stock <= 5 ? 'bg-amber-50 text-amber-700' : 'bg-emerald-50 text-emerald-700';
    return <span className={`inline-flex rounded-lg px-2 py-1 text-xs font-semibold ${style}`}>{Number(stock).toLocaleString()} available</span>;
}

function Status({ value }: { value: string }) {
    const style = value === 'active' ? 'bg-emerald-50 text-emerald-700' : value === 'draft' ? 'bg-amber-50 text-amber-700' : 'bg-slate-100 text-slate-500';
    return <span className={`inline-flex rounded-lg px-2 py-1 text-xs font-semibold capitalize ${style}`}>{value}</span>;
}

function FilterSelect({ label, value, onChange, options }: { label: string; value: string; onChange: (value: string) => void; options: string[][] }) {
    return <select aria-label={label} value={value} onChange={(e) => onChange(e.target.value)} className="min-h-11 rounded-xl border-slate-200 text-sm text-slate-600 focus:border-[#FE6207] focus:ring-[#FE6207]/20"><option value="">{label}</option>{options.map(([id, name]) => <option key={id} value={id}>{name}</option>)}</select>;
}
