import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { PageProps } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';

interface OrderItem {
    id: number;
    item_name: string;
    description?: string | null;
    quantity: string;
    unit_price: string;
    discount: string;
    tax: string;
    line_total: string;
}

interface HistoryItem {
    id: number;
    previous_status?: string | null;
    new_status: string;
    note?: string | null;
    created_at: string;
    user?: { name: string } | null;
}

interface Order {
    id: number;
    order_number: string;
    channel: string;
    currency: string;
    subtotal: string;
    discount_total: string;
    tax_total: string;
    shipping_total: string;
    grand_total: string;
    paid_total: string;
    balance_total: string;
    payment_status: string;
    fulfilment_status: string;
    status: string;
    customer_note?: string | null;
    internal_note?: string | null;
    created_at: string;
    customer?: { id: number; name: string; company_name?: string | null; phone?: string | null; email?: string | null } | null;
    location?: { id: number; name: string } | null;
    creator?: { name: string } | null;
    items: OrderItem[];
    status_history: HistoryItem[];
    invoice?: { id: number; invoice_number: string } | null;
    public_token?: string | null;
    payment_method?: string | null;
    reservation_expires_at?: string | null;
    stock_finalized_at?: string | null;
    payments: { id: number; reference: string; method: string; amount: string; status: string; proof_path?: string | null; notes?: string | null; receipt?: { id: number; receipt_number: string } | null }[];
    fulfilment?: { id: number; method: string; status: string; tracking_number?: string | null; shipping_provider?: string | null; instructions?: string | null; address_line?: string | null; city?: string | null; state?: string | null; pickup_location?: { name: string; address?: string | null; city?: string | null; state?: string | null } | null } | null;
}

const nextActions: Record<string, { status: string; label: string }[]> = {
    pending: [{ status: 'confirmed', label: 'Confirm order' }],
    confirmed: [{ status: 'processing', label: 'Start processing' }],
    processing: [
        { status: 'ready_for_pickup', label: 'Ready for pickup' },
        { status: 'shipped', label: 'Mark shipped' },
    ],
    ready_for_pickup: [{ status: 'shipped', label: 'Mark shipped' }],
    shipped: [{ status: 'delivered', label: 'Mark delivered' }],
    delivered: [{ status: 'completed', label: 'Complete order' }],
};

export default function OrderShow({ order, currency }: { order: Order; currency: string }) {
    const { auth } = usePage<PageProps>().props;
    const money = (value: string) => new Intl.NumberFormat('en-NG', { style: 'currency', currency, maximumFractionDigits: 2 }).format(Number(value));
    const actions = nextActions[order.status] ?? [];
    const updateStatus = (status: string) => router.patch(route('orders.status', order.id), { status }, { preserveScroll: true });
    const cancel = () => {
        const note = window.prompt('Why is this order being cancelled?');
        if (note?.trim()) router.delete(route('orders.cancel', order.id), { data: { note: note.trim() }, preserveScroll: true });
    };
    const saveTracking = () => {
        const tracking_number = window.prompt('Tracking number', order.fulfilment?.tracking_number || '') ?? undefined;
        if (tracking_number === undefined) return;
        const shipping_provider = window.prompt('Delivery provider', order.fulfilment?.shipping_provider || '') ?? '';
        router.patch(route('orders.fulfilment', order.id), { tracking_number, shipping_provider }, { preserveScroll: true });
    };
    const reviewPayment = (id: number, action: 'confirm'|'reject') => {
        if (action === 'confirm') router.patch(route('payments.confirm', id), {}, { preserveScroll: true });
        else { const reason = window.prompt('Why is this proof rejected?'); if (reason?.trim()) router.patch(route('payments.reject', id), { reason }, { preserveScroll: true }); }
    };

    return <AuthenticatedLayout>
        <Head title={order.order_number} />
        <div className="px-4 py-7 sm:px-6 lg:px-8 lg:py-8">
            <div className="mx-auto max-w-6xl">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <Link href={route('orders.index')} className="text-sm font-semibold text-[#D94E00]">← Orders</Link>
                        <div className="mt-2 flex flex-wrap items-center gap-3">
                            <h1 className="text-2xl font-semibold tracking-[-0.03em] text-[#040B26] sm:text-3xl">{order.order_number}</h1>
                            <Badge value={order.status} />
                            <Badge value={order.payment_status} />
                        </div>
                        <p className="mt-2 text-sm capitalize text-slate-500">{order.channel} sale · {new Date(order.created_at).toLocaleString()} · {order.location?.name}</p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {order.invoice ? <Link href={route('invoices.show', order.invoice.id)} className="min-h-11 rounded-xl bg-[#FE6207] px-4 py-3 text-sm font-semibold text-white">View {order.invoice.invoice_number}</Link> : auth.permissions.includes('create_invoices') && <button onClick={() => router.post(route('orders.invoice', order.id))} className="min-h-11 rounded-xl bg-[#FE6207] px-4 text-sm font-semibold text-white">Create invoice</button>}
                        {actions.map((action) => <button key={action.status} onClick={() => updateStatus(action.status)} className="min-h-11 rounded-xl bg-[#040B26] px-4 text-sm font-semibold text-white">{action.label}</button>)}
                        {auth.permissions.includes('cancel_orders') && !['cancelled', 'completed'].includes(order.status) && <button onClick={cancel} className="min-h-11 rounded-xl border border-rose-200 px-4 text-sm font-semibold text-rose-600">Cancel order</button>}
                    </div>
                </div>

                <div className="mt-7 grid gap-5 lg:grid-cols-[1fr_330px]">
                    <div className="space-y-5">
                        <section className="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
                            <div className="border-b border-slate-100 px-5 py-4"><h2 className="font-semibold text-[#040B26]">Order items</h2></div>
                            <div className="divide-y divide-slate-100">
                                {order.items.map((item) => <div key={item.id} className="p-5">
                                    <div className="flex items-start justify-between gap-4">
                                        <div><p className="font-semibold text-slate-800">{item.item_name}</p>{item.description && <p className="mt-1 text-sm text-slate-500">{item.description}</p>}<p className="mt-2 text-xs text-slate-400">{Number(item.quantity).toLocaleString()} × {money(item.unit_price)}</p></div>
                                        <p className="font-semibold text-[#040B26]">{money(item.line_total)}</p>
                                    </div>
                                    {(Number(item.discount) > 0 || Number(item.tax) > 0) && <p className="mt-2 text-xs text-slate-400">Discount {money(item.discount)} · Tax {money(item.tax)}</p>}
                                </div>)}
                            </div>
                        </section>

                        <section className="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
                            <h2 className="font-semibold text-[#040B26]">Status history</h2>
                            <div className="mt-5 space-y-4">
                                {order.status_history.map((history) => <div key={history.id} className="flex gap-3">
                                    <span className="mt-1 h-2.5 w-2.5 shrink-0 rounded-full bg-[#FE6207]" />
                                    <div><p className="text-sm font-semibold capitalize text-slate-700">{history.new_status.replaceAll('_', ' ')}</p>{history.note && <p className="mt-1 text-sm text-slate-500">{history.note}</p>}<p className="mt-1 text-xs text-slate-400">{history.user?.name || 'System'} · {new Date(history.created_at).toLocaleString()}</p></div>
                                </div>)}
                            </div>
                        </section>

                        {order.payments?.length > 0 && <section className="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm"><h2 className="font-semibold text-[#040B26]">Payments</h2><div className="mt-4 space-y-3">{order.payments.map((payment) => <div key={payment.id} className="rounded-2xl bg-slate-50 p-4"><div className="flex flex-wrap items-start justify-between gap-3"><div><p className="text-sm font-semibold capitalize text-slate-700">{payment.method.replaceAll('_',' ')} · {money(payment.amount)}</p><p className="mt-1 text-xs text-slate-500">{payment.reference} · <span className="capitalize">{payment.status.replaceAll('_',' ')}</span></p></div><div className="flex flex-wrap gap-2">{payment.proof_path && <a href={route('payments.proof', payment.id)} className="rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold">View proof</a>}{['pending','under_review'].includes(payment.status) && auth.permissions.includes('record_payments') && <><button onClick={() => reviewPayment(payment.id,'confirm')} className="rounded-lg bg-emerald-600 px-3 py-2 text-xs font-semibold text-white">Approve payment</button><button onClick={() => reviewPayment(payment.id,'reject')} className="rounded-lg bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-700">Reject</button></>}</div></div>{payment.notes && <p className="mt-2 text-xs text-slate-500">{payment.notes}</p>}</div>)}</div></section>}

                        {order.fulfilment && <section className="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm"><div className="flex items-start justify-between gap-3"><div><h2 className="font-semibold text-[#040B26]">{order.fulfilment.method === 'pickup' ? 'Pickup' : order.fulfilment.method === 'digital' ? 'Digital fulfilment' : 'Delivery'}</h2><p className="mt-1 text-sm capitalize text-slate-500">{order.fulfilment.status.replaceAll('_',' ')}</p></div>{order.fulfilment.method === 'delivery' && <button onClick={saveTracking} className="rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold">Add tracking</button>}</div>{order.fulfilment.address_line && <p className="mt-4 text-sm leading-6 text-slate-600">{[order.fulfilment.address_line,order.fulfilment.city,order.fulfilment.state].filter(Boolean).join(', ')}</p>}{order.fulfilment.pickup_location && <p className="mt-4 text-sm leading-6 text-slate-600">{[order.fulfilment.pickup_location.name,order.fulfilment.pickup_location.address,order.fulfilment.pickup_location.city,order.fulfilment.pickup_location.state].filter(Boolean).join(', ')}</p>}{order.fulfilment.tracking_number && <div className="mt-4 rounded-2xl bg-[#FFF8F3] p-3 text-sm"><strong>{order.fulfilment.shipping_provider || 'Delivery provider'}</strong> · {order.fulfilment.tracking_number}</div>}</section>}

                        {(order.customer_note || order.internal_note) && <section className="grid gap-4 rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:grid-cols-2">
                            {order.customer_note && <div><p className="text-xs font-semibold uppercase tracking-wide text-slate-400">Customer note</p><p className="mt-2 text-sm text-slate-600">{order.customer_note}</p></div>}
                            {order.internal_note && <div><p className="text-xs font-semibold uppercase tracking-wide text-slate-400">Internal note</p><p className="mt-2 text-sm text-slate-600">{order.internal_note}</p></div>}
                        </section>}
                    </div>

                    <aside className="space-y-5 lg:sticky lg:top-24 lg:self-start">
                        <section className="rounded-3xl bg-[#040B26] p-5 text-white">
                            <h2 className="font-semibold">Order summary</h2>
                            <dl className="mt-5 space-y-3 text-sm"><Total label="Subtotal" value={money(order.subtotal)} /><Total label="Discount" value={`− ${money(order.discount_total)}`} /><Total label="Tax" value={money(order.tax_total)} /><Total label="Delivery" value={money(order.shipping_total)} /></dl>
                            <div className="mt-5 flex justify-between border-t border-white/10 pt-5"><span className="text-sm text-slate-400">Total</span><strong className="text-2xl">{money(order.grand_total)}</strong></div>
                            <div className="mt-5 space-y-2 rounded-2xl bg-white/5 p-3 text-sm"><Total label="Paid" value={money(order.paid_total)} /><Total label="Balance" value={money(order.balance_total)} /></div>
                            <p className="mt-4 text-xs leading-5 text-slate-400">{order.stock_finalized_at ? 'Payment is confirmed and reserved stock has been finalised.' : order.reservation_expires_at ? `Stock is reserved until ${new Date(order.reservation_expires_at).toLocaleString()}.` : 'Inventory is reserved until payment, cancellation or reservation expiry.'}</p>
                            {order.public_token && <a href={route('public.orders.track.show', order.public_token)} target="_blank" className="mt-4 block rounded-xl bg-white/10 px-3 py-2.5 text-center text-xs font-semibold">Open customer tracking</a>}
                        </section>

                        <section className="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
                            <h2 className="font-semibold text-[#040B26]">Customer</h2>
                            {order.customer ? <><p className="mt-4 font-semibold text-slate-700">{order.customer.company_name || order.customer.name}</p><p className="mt-1 text-sm text-slate-500">{order.customer.phone || order.customer.email || 'No contact detail'}</p><Link href={route('customers.show', order.customer.id)} className="mt-4 inline-flex text-sm font-semibold text-[#D94E00]">View customer →</Link></> : <p className="mt-4 text-sm text-slate-500">Walk-in customer</p>}
                            <div className="mt-5 border-t border-slate-100 pt-4"><p className="text-xs uppercase tracking-wide text-slate-400">Created by</p><p className="mt-1 text-sm font-medium text-slate-600">{order.creator?.name || 'Unknown'}</p></div>
                        </section>
                    </aside>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>;
}

function Total({ label, value }: { label: string; value: string }) {
    return <div className="flex justify-between gap-4"><dt className="text-slate-400">{label}</dt><dd className="font-medium">{value}</dd></div>;
}

function Badge({ value }: { value: string }) {
    const colour = ['paid', 'confirmed', 'completed'].includes(value) ? 'bg-emerald-50 text-emerald-700' : value === 'cancelled' ? 'bg-rose-50 text-rose-700' : 'bg-amber-50 text-amber-700';
    return <span className={`inline-flex rounded-lg px-2 py-1 text-xs font-semibold capitalize ${colour}`}>{value.replaceAll('_', ' ')}</span>;
}
