<?php

namespace App\Console\Commands;

use App\Models\Vehicle;
use App\Services\SystemLogService;
use App\Services\Tracking\TraccarService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

class SendTrackerCommand extends Command
{
    protected $signature = 'tracker:send-command
                            {vehicle_id : The Fleetwize vehicle ID (e.g. 17)}
                            {payload : The command string (e.g. "getver" or "setparam 11000:1")}
                            {--type=custom : Traccar command type (custom, engineStop, engineResume)}';

    protected $description = 'Send a GPRS command over TCP to a vehicle tracker via TraccarService';

    public function handle(TraccarService $traccar, SystemLogService $systemLog): int
    {
        $vehicle = Vehicle::findOrFail((int) $this->argument('vehicle_id'));

        if (! $vehicle->traccar_device_id) {
            $this->error("Vehicle {$vehicle->id} has no traccar_device_id.");

            return self::FAILURE;
        }

        $payload = (string) $this->argument('payload');
        $type = (string) $this->option('type');

        $response = $traccar->sendCommand(
            (int) $vehicle->traccar_device_id,
            $payload,
            $type
        );

        $isHighRisk = in_array($type, ['engineStop', 'engineResume'], true)
            || str_contains(strtolower($payload), 'setdigout');

        $systemLog->log(
            event: 'command.cli_sent',
            description: sprintf(
                'CLI tracker command sent to vehicle %s: %s',
                $vehicle->license_plate ?: "#{$vehicle->id}",
                $payload,
            ),
            subject: $vehicle,
            metadata: [
                'traccar_device_id' => (int) $vehicle->traccar_device_id,
                'type' => $type,
                'command' => $payload,
                'source' => 'artisan_cli',
            ],
            category: 'command',
            severity: $isHighRisk ? 'critical' : 'warning',
        );

        $this->info("Command dispatched to Vehicle {$vehicle->id} (Traccar Device {$vehicle->traccar_device_id}):");
        $this->line(json_encode($response, JSON_PRETTY_PRINT));

        return self::SUCCESS;
    }
}