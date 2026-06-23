import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { CheckCircle, XCircle, Clock, Truck, ArrowLeft } from 'lucide-react';
import { OrderStatusBadge } from '@/components/order-status-badge';
import { useEchoChannel } from '@/hooks/use-echo';
import { useFlashToast } from '@/hooks/use-flash-toast';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import * as ordersRoute from '@/actions/App/Http/Controllers/OrderController';
import type { Auth, Order, PageProps, Room } from '@/types';

type RealtimeOrderPayload = {
    order: Order;
};

type DtDataPayload = Partial<Order> & {
    order_id: number;
};

type LegacyOrderRelations = {
    departure_room?: Room;
    arrival_room?: Room;
    cancelled_by?: { name?: string | null };
    cancellation_reason?: string | null;
};

function isRealtimeOrderPayload(data: unknown): data is RealtimeOrderPayload {
    return typeof data === 'object' && data !== null && 'order' in data;
}

function isDtDataPayload(data: unknown): data is DtDataPayload {
    return typeof data === 'object' && data !== null && 'order_id' in data;
}

function getDepartureRoomName(order: Order): string | undefined {
    const legacyOrder = order as Order & LegacyOrderRelations;

    return order.departure_room?.name ?? legacyOrder.departure_room?.name ?? undefined;
}

function getArrivalRoomName(order: Order): string | undefined {
    const legacyOrder = order as Order & LegacyOrderRelations;

    return order.arrival_room?.name ?? legacyOrder.arrival_room?.name ?? undefined;
}

function getCancelledByName(order: Order): string | undefined {
    const legacyOrder = order as Order & LegacyOrderRelations;

    return legacyOrder.cancelled_by?.name ?? undefined;
}

function getCancellationReason(order: Order): string | undefined {
    const legacyOrder = order as Order & LegacyOrderRelations;

    return legacyOrder.cancellation_reason ?? undefined;
}

type Props = PageProps & {
    order: Order;
    auth: Auth;
};

export default function OrderShow({ order: initialOrder, auth }: Props) {
    const [order, setOrder] = useState(initialOrder);
    const [showCancelForm, setShowCancelForm] = useState(false);

    useFlashToast();

    const cancelForm = useForm({ reason: '' });

    // Live updates for this specific order
    useEchoChannel('orders', {
        OrderStatusUpdated: (data: unknown) => {
            if (!isRealtimeOrderPayload(data)) {
                return;
            }

            if (data.order.id === order.id) {
                setOrder((prev) => ({ ...prev, ...data.order }));
            }
        },
        DtDataReceived: (data: unknown) => {
            if (!isDtDataPayload(data)) {
                return;
            }

            if (data.order_id === order.id) {
                setOrder((prev) => ({ ...prev, ...data }));
            }
        },
    });

    const isManager = auth.user.role === 'manager';
    const canDeliver = isManager && order.status === 'in_transit';
    const canCancel = isManager && (order.status === 'pending' || order.status === 'in_transit');

    function handleDeliver() {
        router.post(ordersRoute.deliver.url({ order: order.id }), {}, {
            preserveState: true,
        });
    }

    function handleCancel(e: React.FormEvent) {
        e.preventDefault();
        cancelForm.post(ordersRoute.cancel.url({ order: order.id }), {
            onSuccess: () => setShowCancelForm(false),
        });
    }

    return (
        <>
            <Head title={`Commission ${order.reference}`} />

            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                {/* Back button */}
                <div className="flex items-center gap-4">
                    <Button variant="ghost" size="sm" onClick={() => window.history.back()}>
                        <ArrowLeft className="mr-1 h-4 w-4" />
                        Retour
                    </Button>
                    <div>
                        <h1 className="text-xl font-bold font-mono">{order.reference}</h1>
                        <div className="mt-0.5">
                            <OrderStatusBadge status={order.status} />
                        </div>
                    </div>

                    {/* Manager actions */}
                    {isManager && (
                        <div className="ml-auto flex gap-2">
                            {canDeliver && (
                                <Button size="sm" onClick={handleDeliver}>
                                    <CheckCircle className="mr-1.5 h-4 w-4" />
                                    Marquer livré
                                </Button>
                            )}
                            {canCancel && !showCancelForm && (
                                <Button size="sm" variant="destructive" onClick={() => setShowCancelForm(true)}>
                                    <XCircle className="mr-1.5 h-4 w-4" />
                                    Annuler
                                </Button>
                            )}
                        </div>
                    )}
                </div>

                {/* Cancel form */}
                {showCancelForm && (
                    <Card className="border-destructive">
                        <CardHeader className="pb-3">
                            <CardTitle className="text-base text-destructive">Annuler la commission</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={handleCancel} className="space-y-3">
                                <div className="space-y-1.5">
                                    <Label htmlFor="reason">Motif d'annulation</Label>
                                    <Textarea
                                        id="reason"
                                        value={cancelForm.data.reason}
                                        onChange={(e) => cancelForm.setData('reason', e.target.value)}
                                        placeholder="Expliquez la raison de l'annulation..."
                                        rows={3}
                                    />
                                    {cancelForm.errors.reason && (
                                        <p className="text-sm text-destructive">{cancelForm.errors.reason}</p>
                                    )}
                                </div>
                                <div className="flex gap-2">
                                    <Button type="submit" variant="destructive" size="sm" disabled={cancelForm.processing}>
                                        Confirmer l'annulation
                                    </Button>
                                    <Button type="button" variant="outline" size="sm" onClick={() => setShowCancelForm(false)}>
                                        Annuler
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                )}

                <div className="grid gap-6 lg:grid-cols-2">
                    {/* Order details */}
                    <Card>
                        <CardHeader>
                            <CardTitle>Détails de la commission</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <Detail label="Salle de départ" value={getDepartureRoomName(order)} />
                            <Detail label="Salle d'arrivée" value={getArrivalRoomName(order)} />
                            <Detail
                                label="Date prévue"
                                value={order.expected_delivery_at
                                    ? new Date(order.expected_delivery_at).toLocaleString('fr-FR')
                                    : undefined}
                            />
                            {order.planned_sequence && (
                                <Detail label="Séquence de livraison" value={`#${order.planned_sequence}`} />
                            )}
                            {order.creator && (
                                <Detail label="Créé par" value={order.creator.name} />
                            )}
                            <Detail
                                label="Créé le"
                                value={order.created_at
                                    ? new Date(order.created_at).toLocaleString('fr-FR')
                                    : undefined}
                            />
                            {order.content && (
                                <div>
                                    <p className="text-sm font-medium text-muted-foreground">Contenu</p>
                                    <p className="mt-1 text-sm whitespace-pre-wrap">{order.content}</p>
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    {/* Digital Twin data */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <Truck className="h-4 w-4" />
                                Données du jumeau numérique
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {order.dt_salle_id_depart ? (
                                <>
                                    <Detail label="Salle départ (DT)" value={order.dt_salle_id_depart} />
                                    <Detail label="Salle arrivée (DT)" value={order.dt_salle_id_arrivee} />
                                    <Detail
                                        label="Départ prévu"
                                        value={order.dt_date_depart
                                            ? new Date(order.dt_date_depart).toLocaleString('fr-FR')
                                            : undefined}
                                    />
                                    <Detail
                                        label="Arrivée prévue"
                                        value={order.dt_date_arrivee
                                            ? new Date(order.dt_date_arrivee).toLocaleString('fr-FR')
                                            : undefined}
                                    />
                                    {order.dt_duree && (
                                        <div>
                                            <p className="text-sm font-medium text-muted-foreground">Durée estimée</p>
                                            <p className="mt-1 text-sm">
                                                {order.dt_duree.heure}h {order.dt_duree.minute}min
                                            </p>
                                        </div>
                                    )}
                                </>
                            ) : (
                                <div className="flex flex-col items-center justify-center py-8 text-center text-muted-foreground">
                                    <Clock className="mb-2 h-8 w-8 opacity-30" />
                                    <p className="text-sm">En attente des données du jumeau numérique</p>
                                    <p className="text-xs mt-1">Les données s'afficheront en temps réel</p>
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    {/* Cancellation info */}
                    {order.status === 'cancelled' && (
                        <Card className="border-destructive/50 lg:col-span-2">
                            <CardHeader>
                                <CardTitle className="text-destructive">Commission annulée</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                {getCancelledByName(order) && (
                                    <Detail label="Annulée par" value={getCancelledByName(order)} />
                                )}
                                {order.cancelled_at && (
                                    <Detail
                                        label="Date d'annulation"
                                        value={new Date(order.cancelled_at).toLocaleString('fr-FR')}
                                    />
                                )}
                                {getCancellationReason(order) && (
                                    <div>
                                        <p className="text-sm font-medium text-muted-foreground">Motif</p>
                                        <p className="mt-1 text-sm">{getCancellationReason(order)}</p>
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                    )}
                </div>
            </div>
        </>
    );
}

function Detail({ label, value }: { label: string; value?: string | null }) {
    if (!value) return null;
    return (
        <div>
            <p className="text-sm font-medium text-muted-foreground">{label}</p>
            <p className="mt-0.5 text-sm">{value}</p>
        </div>
    );
}
