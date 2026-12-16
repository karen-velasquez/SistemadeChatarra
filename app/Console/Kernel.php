<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // Crear lotes de entrega semanal para todos los proveedores cada viernes a medianoche
        $schedule->command('lotes:crear-semana --forzar')
            ->weeklyOn(5, '23:00') // viernes 23:00
            ->withoutOverlapping()
            ->runInBackground();

        // Procesa la cola (jobs en segundo plano, ej. Impresión Masiva) cada
        // minuto. --stop-when-empty hace que el comando termine solo apenas no
        // queda trabajo pendiente, en vez de quedar corriendo indefinidamente
        // — necesario en hosting compartido, donde no hay un worker persistente.
        $schedule->command('queue:work --stop-when-empty --max-time=50')
            ->everyMinute()
            ->withoutOverlapping()
            ->runInBackground();
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
