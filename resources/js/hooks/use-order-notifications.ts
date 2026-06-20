import { toast } from 'sonner';
import { useEchoChannel } from '@/hooks/use-echo';
import type { Order } from '@/types';

/**
 * Subscribe to real-time order updates and show toast notifications.
 */
export function useOrderNotifications() {
    useEchoChannel<{ order: Order }>('orders', 'OrderCreated', ({ order }) => {
        toast.info(`Nouvelle commande ${order.reference}`, {
            description: `${order.departure_room} → ${order.arrival_room}`,
        });
    });

    useEchoChannel<{ order: Order }>('orders', 'OrderStatusUpdated', ({ order }) => {
        const messages: Record<string, string> = {
            delivered: `✅ Commande ${order.reference} livrée`,
            cancelled: `❌ Commande ${order.reference} annulée`,
            in_transit: `🚀 Commande ${order.reference} en transit`,
        };
        const msg = messages[order.status] ?? `Commande ${order.reference} mise à jour`;
        toast(msg);
    });
}
