import { Head, useForm } from '@inertiajs/react';
import { Send } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { Label } from '@/components/ui/label';
import { useFlashToast } from '@/hooks/use-flash-toast';
import * as ordersRoute from '@/actions/App/Http/Controllers/OrderController';
import type { Room, PageProps } from '@/types';

type Props = PageProps & {
    rooms: Room[];
    medications: Array<{ id: number; name: string; code: string }>;
};

type OrderFormData = {
    arrival_room_id: string;
    expected_delivery_at: string;
    is_critical: boolean;
    medication_ids: number[];
    notes: string;
};

export default function OrderCreate({ rooms, medications }: Props) {
    useFlashToast();

    const { data, setData, post, processing, errors, reset } = useForm<OrderFormData>({
        arrival_room_id: '',
        expected_delivery_at: '',
        is_critical: false,
        medication_ids: [],
        notes: '',
    });

    function handleSubmit(e: React.FormEvent) {
        e.preventDefault();
        post(ordersRoute.store.url(), { onSuccess: () => reset() });
    }

    function toggleMedication(id: number) {
        if (data.medication_ids.includes(id)) {
            setData('medication_ids', data.medication_ids.filter((item) => item !== id));
            return;
        }

        setData('medication_ids', [...data.medication_ids, id]);
    }

    return (
        <>
            <Head title="Nouvelle commission" />

            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight">Nouvelle commission</h1>
                    <p className="text-muted-foreground">Créer un ordre de livraison (départ ajouté automatiquement)</p>
                </div>

                <form onSubmit={handleSubmit}>
                    <Card className="mx-auto w-full max-w-3xl">
                        <CardHeader>
                            <CardTitle>Détails de la commission</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-5">
                            <div className="space-y-1.5">
                                <Label htmlFor="arrival_room_id">
                                    Salle <span className="text-destructive">*</span>
                                </Label>
                                <select
                                    id="arrival_room_id"
                                    value={data.arrival_room_id}
                                    onChange={(e) => setData('arrival_room_id', e.target.value)}
                                    className="flex h-10 w-full rounded-md border border-input bg-background px-3 py-1 text-sm shadow-sm"
                                >
                                    <option value="">Sélectionner une salle</option>
                                    {rooms.map((room) => (
                                        <option key={room.id} value={room.id}>
                                            {room.name}
                                        </option>
                                    ))}
                                </select>
                                {errors.arrival_room_id && (
                                    <p className="text-sm text-destructive">{errors.arrival_room_id}</p>
                                )}
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="expected_delivery_at">
                                    Date<span className="text-destructive">*</span>
                                </Label>
                                <input
                                    id="expected_delivery_at"
                                    type="datetime-local"
                                    value={data.expected_delivery_at}
                                    onChange={(e) => setData('expected_delivery_at', e.target.value)}
                                    className="flex h-10 w-full rounded-md border border-input bg-background px-3 py-1 text-sm shadow-sm"
                                />
                                {errors.expected_delivery_at && (
                                    <p className="text-sm text-destructive">{errors.expected_delivery_at}</p>
                                )}
                            </div>

                            <label className="flex items-center gap-2 rounded-md border p-3 text-sm">
                                <input
                                    type="checkbox"
                                    checked={data.is_critical}
                                    onChange={(e) => setData('is_critical', e.target.checked)}
                                    className="h-4 w-4"
                                />
                                <span className="font-medium">Commission critique</span>
                            </label>

                            <div className="space-y-2">
                                <Label>
                                    Médicaments <span className="text-destructive">*</span>
                                </Label>
                                <div className="flex flex-wrap gap-2 rounded-lg border bg-muted/20 p-3">
                                    {medications.map((medication) => {
                                        const selected = data.medication_ids.includes(medication.id);
                                        return (
                                            <button
                                                key={medication.id}
                                                type="button"
                                                onClick={() => toggleMedication(medication.id)}
                                                className={`rounded-full border px-3 py-1.5 text-sm transition ${selected
                                                    ? 'border-primary bg-primary text-primary-foreground'
                                                    : 'border-border bg-background hover:border-primary/50'
                                                }`}
                                            >
                                                {medication.name}
                                            </button>
                                        );
                                    })}
                                </div>
                                {data.medication_ids.length > 0 && (
                                    <div className="flex flex-wrap gap-2">
                                        {medications
                                            .filter((medication) => data.medication_ids.includes(medication.id))
                                            .map((medication) => (
                                                <Badge key={medication.id} variant="secondary">{medication.code}</Badge>
                                            ))}
                                    </div>
                                )}
                                {errors.medication_ids && (
                                    <p className="text-sm text-destructive">{errors.medication_ids}</p>
                                )}
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="notes">Notes</Label>
                                <textarea
                                    id="notes"
                                    value={data.notes}
                                    onChange={(e) => setData('notes', e.target.value)}
                                    rows={3}
                                    className="flex w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-sm"
                                    placeholder="Commentaire optionnel"
                                />
                                {errors.notes && (
                                    <p className="text-sm text-destructive">{errors.notes}</p>
                                )}
                            </div>

                            <div className="flex justify-end gap-3">
                                <Button type="button" variant="outline" onClick={() => window.history.back()}>
                                    Annuler
                                </Button>
                                <Button type="submit" disabled={processing}>
                                    <Send className="mr-2 h-4 w-4" />
                                    {processing ? 'Envoi...' : 'Créer la commission'}
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                </form>
            </div>
        </>
    );
}
