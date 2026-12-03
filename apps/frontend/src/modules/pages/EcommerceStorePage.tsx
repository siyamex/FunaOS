import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Download, ShoppingCart } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Input, Label } from '@/components/ui/Input';
import { apiDownload, apiRequest } from '@/lib/api';
import { useAppStore } from '@/store/useAppStore';

interface EcommerceOverview {
  catalog: Array<{ id: string; sku: string; name: string; sale_price: string; tax_rate_percent: string }>;
  coupons: Array<{
    id: string;
    code: string;
    discount_type?: string;
    discount_percent: string;
    discount_amount?: string | null;
    usage_count: number;
    max_uses?: number | null;
    is_active?: boolean;
  }>;
  orders: Array<{
    id: string;
    order_number: string;
    grand_total: string;
    coupon_code: string | null;
    status: string;
    shipping_address?: string | null;
    shipping_carrier?: string | null;
    tracking_number?: string | null;
    contact?: { name: string };
  }>;
  reviews?: Array<{ id: string; product_id: string; author_name: string; rating: number; comment: string }>;
}

export function EcommerceStorePage() {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [cart, setCart] = useState<Array<{ product_id: string; name: string; price: number; quantity: number }>>([]);
  const [customerName, setCustomerName] = useState('Online Shopper');
  const [customerEmail, setCustomerEmail] = useState('shopper@example.com');
  const [shippingAddress, setShippingAddress] = useState('');
  const [couponCode, setCouponCode] = useState('');
  const [newCouponCode, setNewCouponCode] = useState('');
  const [newCouponType, setNewCouponType] = useState<'percent' | 'fixed'>('percent');
  const [newCouponDiscount, setNewCouponDiscount] = useState('15');
  const [carrierDrafts, setCarrierDrafts] = useState<Record<string, { carrier: string; tracking: string }>>({});
  const [reviewProductId, setReviewProductId] = useState('');
  const [reviewAuthor, setReviewAuthor] = useState('');
  const [reviewRating, setReviewRating] = useState('5');
  const [reviewComment, setReviewComment] = useState('');

  const { data: res } = useQuery({
    queryKey: ['ecommerce-overview'],
    queryFn: () => apiRequest<EcommerceOverview>('/ecommerce/overview'),
  });

  const checkoutMutation = useMutation({
    mutationFn: () =>
      apiRequest('/ecommerce/checkout', {
        method: 'POST',
        body: JSON.stringify({
          customer_name: customerName,
          customer_email: customerEmail,
          coupon_code: couponCode || null,
          ...(shippingAddress.trim() ? { shipping_address: shippingAddress.trim() } : {}),
          items: cart.map((c) => ({ product_id: c.product_id, quantity: c.quantity })),
        }),
      }),
    onSuccess: async () => {
      setCart([]);
      setShippingAddress('');
      await queryClient.invalidateQueries({ queryKey: ['ecommerce-overview'] });
      await queryClient.invalidateQueries({ queryKey: ['inventory-overview'] });
      await queryClient.invalidateQueries({ queryKey: ['accounting-overview'] });
      addToast({ title: 'Order paid & synced to ERP Sales/GL', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Checkout failed', description: e.message, variant: 'error' }),
  });

  const saveCartMutation = useMutation({
    mutationFn: () =>
      apiRequest('/ecommerce/cart', {
        method: 'POST',
        body: JSON.stringify({
          session_key: 'storefront-default',
          customer_email: customerEmail || undefined,
          items: cart.map((c) => ({ product_id: c.product_id, quantity: c.quantity })),
        }),
      }),
    onSuccess: () => addToast({ title: 'Cart snapshot saved for recovery', variant: 'success' }),
  });

  const createCouponMutation = useMutation({
    mutationFn: () =>
      apiRequest('/ecommerce/coupons', {
        method: 'POST',
        body: JSON.stringify({
          code: newCouponCode,
          discount_type: newCouponType,
          ...(newCouponType === 'fixed'
            ? { discount_amount: Number(newCouponDiscount), discount_percent: 1 }
            : { discount_percent: Number(newCouponDiscount) }),
        }),
      }),
    onSuccess: async () => {
      setNewCouponCode('');
      await queryClient.invalidateQueries({ queryKey: ['ecommerce-overview'] });
      addToast({ title: 'Coupon created', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Coupon failed', description: e.message, variant: 'error' }),
  });

  const toggleCouponMutation = useMutation({
    mutationFn: (id: string) => apiRequest(`/ecommerce/coupons/${id}/toggle`, { method: 'POST' }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['ecommerce-overview'] });
      addToast({ title: 'Coupon status updated', variant: 'success' });
    },
  });

  const updateOrderStatusMutation = useMutation({
    mutationFn: ({ id, status, carrier, tracking }: { id: string; status: string; carrier?: string; tracking?: string }) =>
      apiRequest(`/ecommerce/orders/${id}/status`, {
        method: 'PATCH',
        body: JSON.stringify({
          status,
          ...(carrier ? { shipping_carrier: carrier } : {}),
          ...(tracking ? { tracking_number: tracking } : {}),
        }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['ecommerce-overview'] });
      addToast({ title: 'Order fulfillment status updated', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Status update failed', description: e.message, variant: 'error' }),
  });

  const reviewMutation = useMutation({
    mutationFn: () =>
      apiRequest('/ecommerce/reviews', {
        method: 'POST',
        body: JSON.stringify({
          product_id: reviewProductId || d?.catalog[0]?.id,
          author_name: reviewAuthor,
          rating: Number(reviewRating),
          comment: reviewComment,
        }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['ecommerce-overview'] });
      setReviewAuthor('');
      setReviewComment('');
      addToast({ title: 'Product review submitted', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Review failed', description: e.message, variant: 'error' }),
  });

  const exportOrders = async () => {
    try {
      await apiDownload('/ecommerce/orders/export', 'ecommerce-orders.csv');
      addToast({ title: 'eCommerce orders CSV downloaded', variant: 'success' });
    } catch (e) {
      addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
    }
  };

  const d = res?.data;

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold tracking-tight text-slate-900">eCommerce Storefront</h1>
          <p className="text-sm text-slate-500">Live product catalog, promotional coupons, and checkout directly linked to Inventory & Accounting.</p>
        </div>
        <Button variant="outline" onClick={exportOrders}>
          <Download className="h-4 w-4" /> Export Orders CSV
        </Button>
      </div>

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:col-span-2">
          {(d?.catalog || []).map((p) => (
            <Card key={p.id} className="p-4 flex flex-col justify-between space-y-3">
              <div>
                <p className="font-mono text-xs text-slate-400">{p.sku}</p>
                <p className="text-sm font-semibold text-slate-900">{p.name}</p>
                <p className="mt-1 text-base font-bold text-indigo-600">${Number(p.sale_price).toFixed(2)}</p>
              </div>
              <Button
                size="sm"
                variant="outline"
                onClick={() =>
                  setCart((prev) => {
                    const idx = prev.findIndex((i) => i.product_id === p.id);
                    if (idx >= 0) {
                      const next = [...prev];
                      next[idx] = { ...next[idx], quantity: next[idx].quantity + 1 };
                      return next;
                    }
                    return [...prev, { product_id: p.id, name: p.name, price: Number(p.sale_price), quantity: 1 }];
                  })
                }
              >
                Add to Cart
              </Button>
            </Card>
          ))}
        </div>

        <Card className="p-4 space-y-3">
          <div className="flex items-center gap-2 border-b border-slate-100 pb-2">
            <ShoppingCart className="h-4 w-4 text-indigo-600" />
            <h2 className="text-sm font-semibold text-slate-900">Checkout Cart ({cart.length})</h2>
          </div>
          {cart.map((c) => (
            <div key={c.product_id} className="flex justify-between text-xs">
              <span>{c.quantity}× {c.name}</span>
              <span className="font-mono">${(c.price * c.quantity).toFixed(2)}</span>
            </div>
          ))}
          <div className="space-y-1">
            <Label htmlFor="ec-name">Customer Name</Label>
            <Input id="ec-name" value={customerName} onChange={(e) => setCustomerName(e.target.value)} />
          </div>
          <div className="space-y-1">
            <Label htmlFor="ec-email">Customer Email</Label>
            <Input id="ec-email" type="email" value={customerEmail} onChange={(e) => setCustomerEmail(e.target.value)} />
          </div>
          <div className="space-y-1">
            <Label htmlFor="ec-ship">Shipping Address</Label>
            <Input id="ec-ship" value={shippingAddress} onChange={(e) => setShippingAddress(e.target.value)} placeholder="220 Market St, Suite 4" />
          </div>
          <div className="space-y-1">
            <Label htmlFor="ec-coup">Coupon Code (Optional)</Label>
            <Input id="ec-coup" value={couponCode} onChange={(e) => setCouponCode(e.target.value)} placeholder="LAUNCH10" />
          </div>
          <div className="flex gap-2">
            <Button className="flex-1" disabled={cart.length === 0} loading={checkoutMutation.isPending} onClick={() => checkoutMutation.mutate()}>
              Complete Online Order
            </Button>
            {cart.length > 0 && (
              <Button variant="outline" loading={saveCartMutation.isPending} onClick={() => saveCartMutation.mutate()}>
                Save Cart
              </Button>
            )}
          </div>
        </Card>
      </div>

      <Card className="p-5 space-y-3">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <h2 className="text-sm font-semibold text-slate-900">Promotional Coupons</h2>
          <div className="flex flex-wrap gap-2">
            <Input
              className="w-32"
              placeholder="SAVE15"
              value={newCouponCode}
              onChange={(e) => setNewCouponCode(e.target.value.toUpperCase())}
            />
            <select
              aria-label="Coupon Discount Type"
              value={newCouponType}
              onChange={(e) => setNewCouponType(e.target.value as 'percent' | 'fixed')}
              className="h-9 rounded-lg border border-slate-200 bg-white px-2 text-xs"
            >
              <option value="percent">% Off</option>
              <option value="fixed">$ Fixed</option>
            </select>
            <Input
              className="w-20"
              type="number"
              min="1"
              value={newCouponDiscount}
              onChange={(e) => setNewCouponDiscount(e.target.value)}
            />
            <Button
              size="sm"
              disabled={!newCouponCode.trim()}
              loading={createCouponMutation.isPending}
              onClick={() => createCouponMutation.mutate()}
            >
              Add Coupon
            </Button>
          </div>
        </div>
        {(d?.coupons || []).length > 0 && (
          <div className="divide-y divide-slate-100 text-xs">
            {d?.coupons.map((c) => (
              <div key={c.id} className="flex items-center justify-between py-2">
                <div className="flex items-center gap-2">
                  <span className="font-mono font-bold text-slate-900">{c.code}</span>
                  <Badge variant="info">
                    {c.discount_type === 'fixed' && c.discount_amount
                      ? `$${Number(c.discount_amount).toFixed(2)} off`
                      : `${Number(c.discount_percent)}% off`}
                  </Badge>
                  <span className="text-slate-500">{c.usage_count} uses</span>
                  <Badge variant={c.is_active === false ? 'neutral' : 'success'}>
                    {c.is_active === false ? 'Paused' : 'Active'}
                  </Badge>
                </div>
                <Button size="sm" variant="outline" onClick={() => toggleCouponMutation.mutate(c.id)}>
                  {c.is_active === false ? 'Activate' : 'Pause'}
                </Button>
              </div>
            ))}
          </div>
        )}
      </Card>

      {(d?.orders || []).length > 0 && (
        <Card className="p-5">
          <h2 className="mb-3 text-sm font-semibold text-slate-900">Recent Online Orders</h2>
          <div className="divide-y divide-slate-100 text-xs">
            {d?.orders.map((o) => {
              const draft = carrierDrafts[o.id] || { carrier: o.shipping_carrier || '', tracking: o.tracking_number || '' };
              return (
                <div key={o.id} className="flex flex-wrap items-center justify-between gap-2 py-2.5">
                  <div>
                    <span className="font-mono font-semibold text-slate-800">{o.order_number} · {o.contact?.name}</span>
                    {(o.shipping_address || o.tracking_number) && (
                      <p className="text-[11px] text-slate-500">
                        {o.shipping_address ? `${o.shipping_address}` : ''}
                        {o.tracking_number ? ` · ${o.shipping_carrier || 'Carrier'}: ${o.tracking_number}` : ''}
                      </p>
                    )}
                  </div>
                  <div className="flex flex-wrap items-center gap-2">
                    {o.coupon_code && <Badge variant="info">{o.coupon_code}</Badge>}
                    <Input
                      className="h-7 w-24 text-[11px]"
                      placeholder="Carrier"
                      value={draft.carrier}
                      onChange={(e) => setCarrierDrafts({ ...carrierDrafts, [o.id]: { ...draft, carrier: e.target.value } })}
                    />
                    <Input
                      className="h-7 w-28 text-[11px]"
                      placeholder="Tracking #"
                      value={draft.tracking}
                      onChange={(e) => setCarrierDrafts({ ...carrierDrafts, [o.id]: { ...draft, tracking: e.target.value } })}
                    />
                    <select
                      aria-label={`Status for ${o.order_number}`}
                      value={o.status}
                      onChange={(e) =>
                        updateOrderStatusMutation.mutate({
                          id: o.id,
                          status: e.target.value,
                          carrier: draft.carrier || undefined,
                          tracking: draft.tracking || undefined,
                        })
                      }
                      className="h-7 rounded border border-slate-200 bg-white px-2 text-xs font-medium text-slate-700"
                    >
                      <option value="paid">paid</option>
                      <option value="packed">packed</option>
                      <option value="shipped">shipped</option>
                      <option value="delivered">delivered</option>
                      <option value="cancelled">cancelled</option>
                    </select>
                    <span className="font-mono font-bold">${Number(o.grand_total).toFixed(2)}</span>
                  </div>
                </div>
              );
            })}
          </div>
        </Card>
      )}

      {(d?.catalog || []).length > 0 && (
        <Card className="p-5 space-y-3 text-xs">
          <h2 className="text-sm font-semibold text-slate-900">Customer Product Reviews ({(d?.reviews || []).length})</h2>
          <div className="flex flex-wrap gap-2">
            <select
              aria-label="Review Product"
              value={reviewProductId || d?.catalog[0]?.id || ''}
              onChange={(e) => setReviewProductId(e.target.value)}
              className="h-9 rounded-lg border border-slate-200 bg-white px-2 text-xs"
            >
              {(d?.catalog || []).map((p) => (
                <option key={p.id} value={p.id}>{p.name}</option>
              ))}
            </select>
            <Input className="w-36" placeholder="Reviewer name" value={reviewAuthor} onChange={(e) => setReviewAuthor(e.target.value)} />
            <select
              aria-label="Rating"
              value={reviewRating}
              onChange={(e) => setReviewRating(e.target.value)}
              className="h-9 rounded-lg border border-slate-200 bg-white px-2 text-xs"
            >
              {[5, 4, 3, 2, 1].map((r) => (
                <option key={r} value={r}>{r} Stars</option>
              ))}
            </select>
            <Input className="flex-1 min-w-44" placeholder="Review comment..." value={reviewComment} onChange={(e) => setReviewComment(e.target.value)} />
            <Button size="sm" disabled={!reviewAuthor.trim() || !reviewComment.trim()} loading={reviewMutation.isPending} onClick={() => reviewMutation.mutate()}>
              Post Review
            </Button>
          </div>
          {(d?.reviews || []).length > 0 && (
            <div className="divide-y divide-slate-100">
              {(d?.reviews || []).map((rev) => (
                <div key={rev.id} className="flex items-center justify-between py-2">
                  <span><strong>{rev.author_name}</strong>: {rev.comment}</span>
                  <Badge variant="success">{rev.rating}/5 ★</Badge>
                </div>
              ))}
            </div>
          )}
        </Card>
      )}
    </div>
  );
}
