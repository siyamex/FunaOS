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
  coupons: Array<{ id: string; code: string; discount_percent: string; usage_count: number; is_active?: boolean }>;
  orders: Array<{ id: string; order_number: string; grand_total: string; coupon_code: string | null; status: string; contact?: { name: string } }>;
}

export function EcommerceStorePage() {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [cart, setCart] = useState<Array<{ product_id: string; name: string; price: number; quantity: number }>>([]);
  const [customerName, setCustomerName] = useState('Online Shopper');
  const [customerEmail, setCustomerEmail] = useState('shopper@example.com');
  const [couponCode, setCouponCode] = useState('');
  const [newCouponCode, setNewCouponCode] = useState('');
  const [newCouponDiscount, setNewCouponDiscount] = useState('15');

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
          items: cart.map((c) => ({ product_id: c.product_id, quantity: c.quantity })),
        }),
      }),
    onSuccess: async () => {
      setCart([]);
      await queryClient.invalidateQueries({ queryKey: ['ecommerce-overview'] });
      await queryClient.invalidateQueries({ queryKey: ['inventory-overview'] });
      await queryClient.invalidateQueries({ queryKey: ['accounting-overview'] });
      addToast({ title: 'Order paid & synced to ERP Sales/GL', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Checkout failed', description: e.message, variant: 'error' }),
  });

  const createCouponMutation = useMutation({
    mutationFn: () =>
      apiRequest('/ecommerce/coupons', {
        method: 'POST',
        body: JSON.stringify({ code: newCouponCode, discount_percent: Number(newCouponDiscount) }),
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
    mutationFn: ({ id, status }: { id: string; status: string }) =>
      apiRequest(`/ecommerce/orders/${id}/status`, {
        method: 'PATCH',
        body: JSON.stringify({ status }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['ecommerce-overview'] });
      addToast({ title: 'Order fulfillment status updated', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Status update failed', description: e.message, variant: 'error' }),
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
            <Label htmlFor="ec-coup">Coupon Code (Optional)</Label>
            <Input id="ec-coup" value={couponCode} onChange={(e) => setCouponCode(e.target.value)} placeholder="LAUNCH10" />
          </div>
          <Button className="w-full" disabled={cart.length === 0} loading={checkoutMutation.isPending} onClick={() => checkoutMutation.mutate()}>
            Complete Online Order
          </Button>
        </Card>
      </div>

      <Card className="p-5 space-y-3">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <h2 className="text-sm font-semibold text-slate-900">Promotional Coupons</h2>
          <div className="flex flex-wrap gap-2">
            <Input
              className="w-36"
              placeholder="SAVE15"
              value={newCouponCode}
              onChange={(e) => setNewCouponCode(e.target.value.toUpperCase())}
            />
            <Input
              className="w-24"
              type="number"
              min="1"
              max="90"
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
                  <Badge variant="info">{Number(c.discount_percent)}% off</Badge>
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
            {d?.orders.map((o) => (
              <div key={o.id} className="flex items-center justify-between py-2">
                <span className="font-mono font-semibold text-slate-800">{o.order_number} · {o.contact?.name}</span>
                <div className="flex items-center gap-2">
                  {o.coupon_code && <Badge variant="info">{o.coupon_code}</Badge>}
                  <select
                    aria-label={`Status for ${o.order_number}`}
                    value={o.status}
                    onChange={(e) => updateOrderStatusMutation.mutate({ id: o.id, status: e.target.value })}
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
            ))}
          </div>
        </Card>
      )}
    </div>
  );
}
