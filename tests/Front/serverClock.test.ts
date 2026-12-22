import { afterEach, beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { useServerClock } from '@/exam/useServerClock';
import { mounted } from './helpers';

const SERVER = '2026-12-22T09:00:00.000+01:00';
const inMinutes = (minutes: number) => new Date(Date.parse(SERVER) + minutes * 60_000).toISOString();

describe('minuterie de l’examen (C3)', () => {
    beforeEach(() => vi.useFakeTimers());
    afterEach(() => vi.useRealTimers());

    it('compte à partir de l’heure du serveur, pas de celle du poste', async () => {
        // Le poste a deux jours de retard.
        vi.setSystemTime(Date.parse(SERVER) - 2 * 86_400_000);
        const { result: clock, app } = mounted(() => useServerClock(SERVER, inMinutes(60)));
        expect(clock.remaining.value).toBe(3600);

        await vi.advanceTimersByTimeAsync(90_000);
        expect(clock.remaining.value).toBe(3510);
        app.unmount();
    });

    it('ne change pas quand le candidat règle son horloge', async () => {
        const { result: clock, app } = mounted(() => useServerClock(SERVER, inMinutes(10)));
        await vi.advanceTimersByTimeAsync(60_000);

        vi.setSystemTime(Date.parse(SERVER) - 3_600_000);
        await vi.advanceTimersByTimeAsync(1000);

        expect(clock.remaining.value).toBe(539);
        app.unmount();
    });

    it('suit le temps ajouté par le surveillant, et s’arrête à zéro', async () => {
        const { result: clock, app } = mounted(() => useServerClock(SERVER, inMinutes(1)));
        clock.deadline.value = inMinutes(6);
        expect(clock.remaining.value).toBe(360);

        await vi.advanceTimersByTimeAsync(400_000);
        expect(clock.remaining.value).toBe(0);
        app.unmount();
    });

    it('se recale à chaque réponse, en retirant la moitié du trajet', async () => {
        const { result: clock, app } = mounted(() => useServerClock(SERVER, inMinutes(10)));
        const sentAt = performance.now();
        await vi.advanceTimersByTimeAsync(2000);
        clock.sync(inMinutes(5), sentAt);

        expect(clock.now()).toBe(Date.parse(SERVER) + 5 * 60_000 + 1000);
        expect(clock.remaining.value).toBe(299);
        app.unmount();
    });

    it('n’affiche pas de minuterie sans échéance', () => {
        const { result: clock, app } = mounted(() => useServerClock(SERVER, null));
        expect(clock.remaining.value).toBeNull();
        app.unmount();
    });
});
