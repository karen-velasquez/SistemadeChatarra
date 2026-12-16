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

        // La cola (jobs en segundo plano, ej. Impresión Masiva) NO se procesa desde
        // aquí: en Hostinger corre con un cron propio, cada minuto:
        //   /usr/bin/php .../chatarra/artisan queue:work --stop-when-empty --max-time=50
        // Lanzarlo desde el scheduler con runInBackground() no funcionaba en ese hosting.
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
