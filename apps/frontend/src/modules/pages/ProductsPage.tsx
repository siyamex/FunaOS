import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { ColumnDef } from '@tanstack/react-table';
import { Download, FolderTree, Pencil, Plus, Tag } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { DataTable } from '@/components/ui/DataTable';
import { Dialog, DialogContent } from '@/components/ui/Dialog';
import { Input, Label } from '@/components/ui/Input';
import { apiDownload, apiRequest } from '@/lib/api';
import { useQuickCreateTrigger } from '@/lib/useQuickCreateTrigger';
import { useAppStore } from '@/store/useAppStore';

interface ProductRow {
  id: string;
  sku: string;
  barcode?: string | null;
  name: string;
  product_type: string;
  uom: string;
  sale_price: string;
  cost_price: string;
  tax_rate_percent: string;
  track_serial_lot?: boolean;
  reorder_min_qty: string;
}

interface PriceListRow {
  id: string;
  name: string;
  currency_code: string;
  is_default: boolean;
  contact?: { id: string; name: string } | null;
  items: Array<{ id: string; min_quantity: string; unit_price: string; discount_percent: string; product?: { sku: string; name: string } | null }>;
}

export function ProductsPage() {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [tab, setTab] = useState<'catalog' | 'pricelists' | 'categories'>('catalog');
  const [open, setOpen] = useState(false);
  useQuickCreateTrigger(() => {
    setTab('catalog');
    setOpen(true);
  });
  const [sku, setSku] = useState('');
  const [barcode, setBarcode] = useState('');
  const [name, setName] = useState('');
  const [productType, setProductType] = useState<'storable' | 'consumable' | 'service'>('storable');
  const [salePrice, setSalePrice] = useState('100');
  const [costPrice, setCostPrice] = useState('60');
  const [taxRate, setTaxRate] = useState('10');
  const [trackSerialLot, setTrackSerialLot] = useState(false);
  const [editProduct, setEditProduct] = useState<ProductRow | null>(null);
  const [editName, setEditName] = useState('');
  const [editSale, setEditSale] = useState('');
  const [editCost, setEditCost] = useState('');
  const [editTax, setEditTax] = useState('');
  const [catCode, setCatCode] = useState('');
  const [catName, setCatName] = useState('');

  const [plName, setPlName] = useState('');
  const [plProdId, setPlProdId] = useState('');
  const [plMinQty, setPlMinQty] = useState('10');
  const [plPrice, setPlPrice] = useState('85');
  const [plDiscount, setPlDiscount] = useState('0');
  const [plValidFrom, setPlValidFrom] = useState('');
  const [plValidTo, setPlValidTo] = useState('');
  const [plDefault, setPlDefault] = useState(true);

  const { data: res } = useQuery({
    queryKey: ['products'],
    queryFn: () => apiRequest<ProductRow[]>('/products'),
  });

  const { data: priceListsRes } = useQuery({
    queryKey: ['products-price-lists'],
    queryFn: () => apiRequest<PriceListRow[]>('/products/price-lists'),
  });

  const { data: catsRes } = useQuery({
    queryKey: ['product-categories'],
    queryFn: () => apiRequest<Array<{ id: string; code: string; name: string }>>('/products/categories'),
  });

  const createCategoryMutation = useMutation({
    mutationFn: () =>
      apiRequest('/products/categories', {
        method: 'POST',
        body: JSON.stringify({ code: catCode, name: catName }),
      }),
    onSuccess: async () => {
      setCatCode('');
      setCatName('');
      await queryClient.invalidateQueries({ queryKey: ['product-categories'] });
      addToast({ title: 'Product category created', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Error', description: e.message, variant: 'error' }),
  });

  const updateProductMutation = useMutation({
    mutationFn: () =>
      apiRequest(`/products/${editProduct!.id}`, {
        method: 'PATCH',
        body: JSON.stringify({
          name: editName,
          sale_price: Number(editSale),
          cost_price: Number(editCost),
          tax_rate_percent: Number(editTax),
        }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['products'] });
      setEditProduct(null);
      addToast({ title: 'Product updated', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Update failed', description: e.message, variant: 'error' }),
  });

  const createPriceListMutation = useMutation({
    mutationFn: () =>
      apiRequest('/products/price-lists', {
        method: 'POST',
        body: JSON.stringify({
          name: plName,
          is_default: plDefault,
          valid_from: plValidFrom || undefined,
          valid_to: plValidTo || undefined,
          items: [
            {
              product_id: plProdId || res?.data[0]?.id,
              min_quantity: Number(plMinQty),
              unit_price: Number(plPrice),
              discount_percent: Number(plDiscount || 0),
            },
          ],
        }),
      }),
    onSuccess: async () => {
      setPlName('');
      setPlValidFrom('');
      setPlValidTo('');
      await queryClient.invalidateQueries({ queryKey: ['products-price-lists'] });
      addToast({ title: 'Price list rule created', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Error', description: e.message, variant: 'error' }),
  });

  const createMutation = useMutation({
    mutationFn: () =>
      apiRequest('/products', {
        method: 'POST',
        body: JSON.stringify({
          sku,
          barcode: barcode || undefined,
          name,
          product_type: productType,
          sale_price: Number(salePrice),
          cost_price: Number(costPrice),
          tax_rate_percent: Number(taxRate),
          track_serial_lot: trackSerialLot,
        }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['products'] });
      setOpen(false);
      setSku('');
      setBarcode('');
      setName('');
      addToast({ title: 'Product added', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Error', description: e.message, variant: 'error' }),
  });

  const columns: ColumnDef<ProductRow>[] = [
    {
      accessorKey: 'sku',
      header: 'SKU',
      cell: ({ row }) => <span className="font-mono text-xs font-semibold text-slate-900">{row.original.sku}</span>,
    },
    { accessorKey: 'name', header: 'Product Name' },
    {
      accessorKey: 'product_type',
      header: 'Type',
      cell: ({ row }) => <Badge variant="info">{row.original.product_type}</Badge>,
    },
    {
      accessorKey: 'sale_price',
      header: 'Sale Price',
      cell: ({ row }) => Number(row.original.sale_price).toFixed(2),
    },
    {
      accessorKey: 'cost_price',
      header: 'Cost',
      cell: ({ row }) => Number(row.original.cost_price).toFixed(2),
    },
    {
      id: 'margin',
      header: 'Margin %',
      cell: ({ row }) => {
        const sale = Number(row.original.sale_price);
        const cost = Number(row.original.cost_price);
        const pct = sale > 0 ? ((sale - cost) / sale) * 100 : 0;
        return `${pct.toFixed(1)}%`;
      },
    },
    {
      accessorKey: 'tax_rate_percent',
      header: 'Tax %',
      cell: ({ row }) => `${Number(row.original.tax_rate_percent).toFixed(1)}%`,
    },
    {
      id: 'edit',
      header: 'Actions',
      cell: ({ row }) => (
        <Button
          size="sm"
          variant="ghost"
          onClick={() => {
            const p = row.original;
            setEditProduct(p);
            setEditName(p.name);
            setEditSale(String(Number(p.sale_price)));
            setEditCost(String(Number(p.cost_price)));
            setEditTax(String(Number(p.tax_rate_percent)));
          }}
        >
          <Pencil className="h-3.5 w-3.5" /> Edit
        </Button>
      ),
    },
  ];

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold tracking-tight text-slate-900">Products & Price Lists</h1>
          <p className="text-sm text-slate-500">Manage SKUs, tax rates, customer pricing, and tiered volume discounts.</p>
        </div>
        <div className="flex items-center gap-2">
          <Button
            variant="outline"
            onClick={async () => {
              try {
                await apiDownload('/products/export', 'funaos-products.csv');
                addToast({ title: 'Product catalog exported to CSV', variant: 'success' });
              } catch (e) {
                addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
              }
            }}
          >
            <Download className="h-4 w-4" /> Export CSV
          </Button>
          <Button onClick={() => setOpen(true)}>
            <Plus className="h-4 w-4" /> New Product
          </Button>
        </div>
      </div>

      <div className="flex gap-2 border-b border-slate-200 pb-2">
        <Button size="sm" variant={tab === 'catalog' ? 'primary' : 'ghost'} onClick={() => setTab('catalog')}>
          Product Catalog
        </Button>
        <Button size="sm" variant={tab === 'pricelists' ? 'primary' : 'ghost'} onClick={() => setTab('pricelists')}>
          <Tag className="h-3.5 w-3.5" /> Price Lists ({priceListsRes?.data.length ?? 0})
        </Button>
        <Button size="sm" variant={tab === 'categories' ? 'primary' : 'ghost'} onClick={() => setTab('categories')}>
          <FolderTree className="h-3.5 w-3.5" /> Categories ({catsRes?.data.length ?? 0})
        </Button>
      </div>

      {tab === 'catalog' ? (
        <DataTable data={res?.data || []} columns={columns} searchPlaceholder="Search SKU or name..." />
      ) : tab === 'categories' ? (
        <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
          <Card className="p-5 space-y-3">
            <h2 className="text-sm font-semibold text-slate-900">New Product Category</h2>
            <div className="space-y-1">
              <Label htmlFor="cat-code">Code</Label>
              <Input id="cat-code" value={catCode} onChange={(e) => setCatCode(e.target.value)} placeholder="HW-ELEC" />
            </div>
            <div className="space-y-1">
              <Label htmlFor="cat-name">Category Name</Label>
              <Input id="cat-name" value={catName} onChange={(e) => setCatName(e.target.value)} placeholder="Electronics & Hardware" />
            </div>
            <Button
              className="w-full"
              loading={createCategoryMutation.isPending}
              disabled={!catCode.trim() || !catName.trim()}
              onClick={() => createCategoryMutation.mutate()}
            >
              Add Category
            </Button>
          </Card>
          <Card className="p-5 lg:col-span-2">
            <h2 className="mb-3 text-sm font-semibold text-slate-900">Catalog Categories</h2>
            {(catsRes?.data || []).length === 0 ? (
              <p className="text-xs text-slate-500">No product categories created yet.</p>
            ) : (
              <div className="divide-y divide-slate-100 text-xs">
                {(catsRes?.data || []).map((c) => (
                  <div key={c.id} className="flex items-center justify-between py-2">
                    <span className="font-semibold text-slate-900">{c.name}</span>
                    <Badge variant="info">{c.code}</Badge>
                  </div>
                ))}
              </div>
            )}
          </Card>
        </div>
      ) : (
        <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
          <Card className="p-5 space-y-3">
            <h2 className="text-sm font-semibold text-slate-900">Create Price List Rule</h2>
            <div className="space-y-1">
              <Label htmlFor="pl-name">Price List Name</Label>
              <Input id="pl-name" value={plName} onChange={(e) => setPlName(e.target.value)} placeholder="Wholesale Tier 10+" />
            </div>
            <div className="space-y-1">
              <Label htmlFor="pl-prod">Product</Label>
              <select
                id="pl-prod"
                value={plProdId || res?.data[0]?.id || ''}
                onChange={(e) => setPlProdId(e.target.value)}
                className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
              >
                {(res?.data || []).map((p) => (
                  <option key={p.id} value={p.id}>{p.sku} — {p.name}</option>
                ))}
              </select>
            </div>
            <div className="grid grid-cols-3 gap-2">
              <div className="space-y-1">
                <Label htmlFor="pl-qty">Min Qty</Label>
                <Input id="pl-qty" type="number" min="1" value={plMinQty} onChange={(e) => setPlMinQty(e.target.value)} />
              </div>
              <div className="space-y-1">
                <Label htmlFor="pl-price">Unit Price</Label>
                <Input id="pl-price" type="number" value={plPrice} onChange={(e) => setPlPrice(e.target.value)} />
              </div>
              <div className="space-y-1">
                <Label htmlFor="pl-disc">Disc %</Label>
                <Input id="pl-disc" type="number" min="0" max="100" value={plDiscount} onChange={(e) => setPlDiscount(e.target.value)} />
              </div>
            </div>
            <div className="grid grid-cols-2 gap-2">
              <div className="space-y-1">
                <Label htmlFor="pl-vfrom">Valid From</Label>
                <Input id="pl-vfrom" type="date" value={plValidFrom} onChange={(e) => setPlValidFrom(e.target.value)} />
              </div>
              <div className="space-y-1">
                <Label htmlFor="pl-vto">Valid To</Label>
                <Input id="pl-vto" type="date" value={plValidTo} onChange={(e) => setPlValidTo(e.target.value)} />
              </div>
            </div>
            <label className="flex items-center gap-2 text-xs text-slate-700">
              <input type="checkbox" checked={plDefault} onChange={(e) => setPlDefault(e.target.checked)} />
              Apply as Company Default Volume List
            </label>
            <Button
              className="w-full"
              loading={createPriceListMutation.isPending}
              disabled={!plName.trim() || !(plProdId || res?.data[0]?.id)}
              onClick={() => createPriceListMutation.mutate()}
            >
              Save Price List
            </Button>
          </Card>

          <div className="space-y-3 lg:col-span-2">
            {(priceListsRes?.data || []).length === 0 ? (
              <Card className="p-6 text-center text-xs text-slate-500">No custom or volume price lists configured yet.</Card>
            ) : (
              (priceListsRes?.data || []).map((pl) => (
                <Card key={pl.id} className="p-4 space-y-2 text-xs">
                  <div className="flex items-center justify-between">
                    <span className="text-sm font-semibold text-slate-900">{pl.name}</span>
                    <div className="flex gap-1.5">
                      {pl.contact && <Badge variant="info">Customer: {pl.contact.name}</Badge>}
                      {pl.is_default && <Badge variant="success">Default</Badge>}
                    </div>
                  </div>
                  <div className="divide-y divide-slate-100">
                    {pl.items.map((it) => (
                      <div key={it.id} className="flex justify-between py-1.5">
                        <span className="font-mono text-slate-700">{it.product?.sku} {it.product?.name} (min {Number(it.min_quantity)})</span>
                        <strong>{pl.currency_code} {Number(it.unit_price).toFixed(2)}</strong>
                      </div>
                    ))}
                  </div>
                </Card>
              ))
            )}
          </div>
        </div>
      )}

      <Dialog open={open} onOpenChange={setOpen}>
        <DialogContent title="Create Product">
          <div className="space-y-3">
            <div className="grid grid-cols-2 gap-3">
              <div className="space-y-1">
                <Label htmlFor="p-sku">SKU</Label>
                <Input id="p-sku" value={sku} onChange={(e) => setSku(e.target.value)} placeholder="HW-101" />
              </div>
              <div className="space-y-1">
                <Label htmlFor="p-type">Type</Label>
                <select
                  id="p-type"
                  value={productType}
                  onChange={(e) => setProductType(e.target.value as typeof productType)}
                  className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
                >
                  <option value="storable">Storable</option>
                  <option value="consumable">Consumable</option>
                  <option value="service">Service</option>
                </select>
              </div>
            </div>
            <div className="space-y-1">
              <Label htmlFor="p-name">Name</Label>
              <Input id="p-name" value={name} onChange={(e) => setName(e.target.value)} />
            </div>
            <div className="space-y-1">
              <Label htmlFor="p-barcode">Barcode (Optional EAN/UPC)</Label>
              <Input id="p-barcode" value={barcode} onChange={(e) => setBarcode(e.target.value)} placeholder="8901234567890" />
            </div>
            <div className="grid grid-cols-3 gap-3">
              <div className="space-y-1">
                <Label htmlFor="p-sale">Sale Price</Label>
                <Input id="p-sale" type="number" value={salePrice} onChange={(e) => setSalePrice(e.target.value)} />
              </div>
              <div className="space-y-1">
                <Label htmlFor="p-cost">Cost Price</Label>
                <Input id="p-cost" type="number" value={costPrice} onChange={(e) => setCostPrice(e.target.value)} />
              </div>
              <div className="space-y-1">
                <Label htmlFor="p-tax">Tax %</Label>
                <Input id="p-tax" type="number" value={taxRate} onChange={(e) => setTaxRate(e.target.value)} />
              </div>
            </div>
            <label className="flex items-center gap-2 text-xs text-slate-700">
              <input type="checkbox" checked={trackSerialLot} onChange={(e) => setTrackSerialLot(e.target.checked)} />
              Track Serial / Lot Numbers
            </label>
            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => setOpen(false)}>Cancel</Button>
              <Button loading={createMutation.isPending} onClick={() => createMutation.mutate()}>Create Product</Button>
            </div>
          </div>
        </DialogContent>
      </Dialog>

      <Dialog open={!!editProduct} onOpenChange={(o) => !o && setEditProduct(null)}>
        <DialogContent title={`Edit Product — ${editProduct?.sku ?? ''}`}>
          <div className="space-y-3">
            <div className="space-y-1">
              <Label htmlFor="ep-name">Name</Label>
              <Input id="ep-name" value={editName} onChange={(e) => setEditName(e.target.value)} />
            </div>
            <div className="grid grid-cols-3 gap-2">
              <div className="space-y-1">
                <Label htmlFor="ep-sale">Sale Price</Label>
                <Input id="ep-sale" type="number" min="0" value={editSale} onChange={(e) => setEditSale(e.target.value)} />
              </div>
              <div className="space-y-1">
                <Label htmlFor="ep-cost">Cost Price</Label>
                <Input id="ep-cost" type="number" min="0" value={editCost} onChange={(e) => setEditCost(e.target.value)} />
              </div>
              <div className="space-y-1">
                <Label htmlFor="ep-tax">Tax %</Label>
                <Input id="ep-tax" type="number" min="0" max="100" value={editTax} onChange={(e) => setEditTax(e.target.value)} />
              </div>
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => setEditProduct(null)}>Cancel</Button>
              <Button loading={updateProductMutation.isPending} disabled={!editName.trim()} onClick={() => updateProductMutation.mutate()}>
                Save Product
              </Button>
            </div>
          </div>
        </DialogContent>
      </Dialog>
    </div>
  );
}
