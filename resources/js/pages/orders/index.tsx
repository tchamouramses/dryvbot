import { Head, Link, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { Plus, Search, Filter, Eye, FileSpreadsheet, FileScan, Package } from 'lucide-react';
import { OrderStatusBadge } from '@/components/order-status-badge';
import { useEchoChannel } from '@/hooks/use-echo';
import { useFlashToast } from '@/hooks/use-flash-toast';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Badge } from '@/components/ui/badge';
import * as ordersRoute from '@/actions/App/Http/Controllers/OrderController';
import type { Auth, Order, Room, PageProps, PaginatedData } from '@/types';

type RealtimeOrderPayload = {
    order: Order;
};

type LegacyOrderRelations = {
    departure_room?: Room;
    arrival_room?: Room;
};

function isRealtimeOrderPayload(data: unknown): data is RealtimeOrderPayload {
    return typeof data === 'object' && data !== null && 'order' in data;
}

function getDepartureRoomName(order: Order): string {
    const legacyOrder = order as Order & LegacyOrderRelations;

    return order.departureRoom?.name ?? legacyOrder.departure_room?.name ?? '—';
}

function getArrivalRoomName(order: Order): string {
    const legacyOrder = order as Order & LegacyOrderRelations;

    return order.arrivalRoom?.name ?? legacyOrder.arrival_room?.name ?? '—';
}

type Props = PageProps & {
    auth: Auth;
    orders: PaginatedData<Order>;
    rooms: Room[];
    filters: {
        status?: string;
        departure_room_id?: string;
    };
};

export default function OrdersIndex({ orders: initialOrders, rooms, filters, auth }: Props) {
    const [orders, setOrders] = useState(initialOrders);
    const [selectedOrder, setSelectedOrder] = useState<Order | null>(null);
    const [ocrLoading, setOcrLoading] = useState(false);
    const [excelInputId] = useState('bulk-excel-import');
    const [ocrInputId] = useState('bulk-ocr-import');

    useFlashToast();

    // Real-time updates: listen for new orders and status changes
    useEchoChannel('orders', {
        OrderCreated: (data: unknown) => {
            if (!isRealtimeOrderPayload(data)) {
                return;
            }

            setOrders((prev) => ({
                ...prev,
                data: [data.order, ...prev.data].slice(0, prev.per_page),
            }));
        },
        OrderStatusUpdated: (data: unknown) => {
            if (!isRealtimeOrderPayload(data)) {
                return;
            }

            setOrders((prev) => ({
                ...prev,
                data: prev.data.map((o) => (o.id === data.order.id ? { ...o, ...data.order } : o)),
            }));
        },
    });

    function applyFilters(e: React.FormEvent<HTMLFormElement>) {
        e.preventDefault();
        const form = e.currentTarget;
        const data = new FormData(form);
        router.get(
            ordersRoute.index.url(),
            Object.fromEntries(data.entries()),
            { preserveState: true, replace: true },
        );
    }

    function clearFilters() {
        router.get(ordersRoute.index.url(), {}, { preserveState: false, replace: true });
    }

    async function handleExcelImport(e: React.ChangeEvent<HTMLInputElement>) {
        const file = e.target.files?.[0];
        if (!file) return;

        const formData = new FormData();
        formData.append('file', file);

        const response = await fetch(ordersRoute.importExcel.url(), {
            method: 'POST',
            body: formData,
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
        });

        if (response.ok) {
            router.reload({ only: ['orders'] });
        }
    }

    async function handleOcrImport(e: React.ChangeEvent<HTMLInputElement>) {
        const file = e.target.files?.[0];
        if (!file) return;

        setOcrLoading(true);
        try {
            const formData = new FormData();
            formData.append('file', file);

            const response = await fetch(ordersRoute.importOcr.url(), {
                method: 'POST',
                body: formData,
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });

            if (response.ok) {
                router.reload({ only: ['orders'] });
            }
        } finally {
            setOcrLoading(false);
        }
    }

    const isManager = auth.user.role === 'manager';

    return (
        <>
            <Head title="Commissions" />

            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                {/* Header */}
                <div className="flex items-center justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">Commissions</h1>
                        <p className="text-muted-foreground">Gérez les commissions</p>
                    </div>
                    <div className="flex items-center gap-2">
                        {!isManager && (
                            <>
                                <input
                                    id={excelInputId}
                                    type="file"
                                    className="hidden"
                                    accept=".xlsx,.xls,.csv"
                                    onChange={handleExcelImport}
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => document.getElementById(excelInputId)?.click()}
                                >
                                    <FileSpreadsheet className="mr-2 h-4 w-4" />
                                    Import Excel
                                </Button>

                                <input
                                    id={ocrInputId}
                                    type="file"
                                    className="hidden"
                                    accept=".pdf,image/*"
                                    onChange={handleOcrImport}
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={ocrLoading}
                                    onClick={() => document.getElementById(ocrInputId)?.click()}
                                >
                                    <FileScan className="mr-2 h-4 w-4" />
                                    {ocrLoading ? 'OCR...' : 'Import OCR'}
                                </Button>
                            </>
                        )}

                        {!isManager && (
                            <Button asChild>
                                <Link href={ordersRoute.create.url()}>
                                    <Plus className="mr-2 h-4 w-4" />
                                    Nouvelle commission
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                {/* Filters */}
                <Card>
                    <CardHeader className="pb-3">
                        <CardTitle className="flex items-center gap-2 text-base">
                            <Filter className="h-4 w-4" />
                            Filtres
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={applyFilters} className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            <select
                                name="status"
                                defaultValue={filters.status ?? ''}
                                className="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm shadow-sm"
                            >
                                <option value="">Tous les statuts</option>
                                <option value="pending">En attente</option>
                                <option value="in_transit">En cours</option>
                                <option value="delivered">Livré</option>
                                <option value="cancelled">Annulé</option>
                            </select>

                            <select
                                name="departure_room_id"
                                defaultValue={filters.departure_room_id ?? ''}
                                className="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm shadow-sm"
                            >
                                <option value="">Toutes les salles de départ</option>
                                {rooms.map((r) => (
                                    <option key={r.id} value={r.id}>{r.name}</option>
                                ))}
                            </select>

                            <div className="flex gap-2 sm:col-span-2 lg:col-span-3">
                                <Button type="submit" size="sm">
                                    <Search className="mr-1 h-3 w-3" />
                                    Filtrer
                                </Button>
                                <Button type="button" variant="outline" size="sm" onClick={clearFilters}>
                                    Réinitialiser
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>

                {/* Orders table */}
                <Card>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Référence</TableHead>
                                    <TableHead>Départ</TableHead>
                                    <TableHead>Arrivée</TableHead>
                                    <TableHead>Date prévue</TableHead>
                                    <TableHead>Statut</TableHead>
                                    {isManager && <TableHead>Pharmacien</TableHead>}
                                    <TableHead className="text-right">Actions</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {orders.data.length === 0 ? (
                                    <TableRow>
                                        <TableCell colSpan={isManager ? 7 : 6} className="py-12 text-center text-muted-foreground">
                                            <Package className="mx-auto mb-3 h-10 w-10 opacity-30" />
                                            Aucune commission trouvée
                                        </TableCell>
                                    </TableRow>
                                ) : (
                                    orders.data.map((order) => (
                                        <TableRow key={order.id}>
                                            <TableCell className="font-mono text-sm font-medium">
                                                {order.reference}
                                                {order.planned_sequence && (
                                                    <Badge variant="outline" className="ml-2 text-xs">
                                                        #{order.planned_sequence}
                                                    </Badge>
                                                )}
                                            </TableCell>
                                            <TableCell>{getDepartureRoomName(order)}</TableCell>
                                            <TableCell>{getArrivalRoomName(order)}</TableCell>
                                            <TableCell>
                                                {order.expected_delivery_at
                                                    ? new Date(order.expected_delivery_at).toLocaleString('fr-FR', {
                                                        dateStyle: 'short',
                                                        timeStyle: 'short',
                                                    })
                                                    : '—'}
                                            </TableCell>
                                            <TableCell>
                                                <OrderStatusBadge status={order.status} />
                                            </TableCell>
                                            {isManager && (
                                                <TableCell className="text-sm text-muted-foreground">
                                                    {order.creator?.name ?? '—'}
                                                </TableCell>
                                            )}
                                            <TableCell className="text-right">
                                                <Button variant="ghost" size="sm" onClick={() => setSelectedOrder(order)}>
                                                    <Eye className="h-4 w-4" />
                                                </Button>
                                            </TableCell>
                                        </TableRow>
                                    ))
                                )}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>

                {/* Pagination */}
                {orders.last_page > 1 && (
                    <div className="flex justify-center gap-2">
                        {orders.links.map((link) => (
                            <Button
                                key={link.label}
                                variant={link.active ? 'default' : 'outline'}
                                size="sm"
                                disabled={!link.url}
                                onClick={() => link.url && router.visit(link.url, { preserveState: true })}
                                dangerouslySetInnerHTML={{ __html: link.label }}
                            />
                        ))}
                    </div>
                )}

                <Dialog open={selectedOrder !== null} onOpenChange={(open) => !open && setSelectedOrder(null)}>
                    <DialogContent className="max-w-2xl">
                        {selectedOrder && (
                            <>
                                <DialogHeader>
                                    <DialogTitle className="font-mono">{selectedOrder.reference}</DialogTitle>
                                    <DialogDescription>Détails de la commission</DialogDescription>
                                </DialogHeader>

                                <div className="grid gap-4 sm:grid-cols-2">
                                    <Info label="Statut" value={<OrderStatusBadge status={selectedOrder.status} />} />
                                    <Info label="Séquence" value={selectedOrder.planned_sequence ? `#${selectedOrder.planned_sequence}` : '—'} />
                                    <Info label="Salle de départ" value={getDepartureRoomName(selectedOrder)} />
                                    <Info label="Salle d'arrivée" value={getArrivalRoomName(selectedOrder)} />
                                    <Info
                                        label="Livraison prévue"
                                        value={selectedOrder.expected_delivery_at
                                            ? new Date(selectedOrder.expected_delivery_at).toLocaleString('fr-FR')
                                            : '—'}
                                    />
                                    <Info
                                        label="Créée le"
                                        value={selectedOrder.created_at
                                            ? new Date(selectedOrder.created_at).toLocaleString('fr-FR')
                                            : '—'}
                                    />
                                </div>

                                {selectedOrder.content && (
                                    <div className="rounded-lg border bg-muted/30 p-3">
                                        <p className="mb-1 text-xs font-semibold text-muted-foreground">Contenu</p>
                                        <p className="text-sm">{selectedOrder.content}</p>
                                    </div>
                                )}
                            </>
                        )}
                    </DialogContent>
                </Dialog>
            </div>
        </>
    );
}

function Info({ label, value }: { label: string; value: ReactNode }) {
    return (
        <div className="rounded-md border p-3">
            <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">{label}</p>
            <div className="mt-1 text-sm">{value}</div>
        </div>
    );
}
