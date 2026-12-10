<?php
declare(strict_types=1);

namespace MkNet\Network;

/**
 * Provider-neutral OLT Telemetry Adapter Interface.
 * Distinguishes manual operator-entered topology from verified live OLT polling.
 */
interface OltAdapterInterface
{
    /**
     * Poll OLT device health & optical PON telemetry.
     *
     * @param array<string, mixed> $oltRow
     * @return array{state:string,source:string,observed_at:?string,pon_readings:array<string,mixed>,error:?string}
     */
    public function pollDevice(array $oltRow): array;
}

final class UnconfiguredOltAdapter implements OltAdapterInterface
{
    public function pollDevice(array $oltRow): array
    {
        $ip = trim((string)($oltRow['mgmt_ip'] ?? ''));
        return [
            'state' => $ip === '' ? 'not_configured' : 'no_live_device_connection',
            'source' => 'manual_inventory_only',
            'observed_at' => null,
            'pon_readings' => [],
            'error' => $ip === ''
                ? 'BLOCKED_EXTERNAL: No OLT management IP or vendor SNMP/API adapter configured.'
                : 'BLOCKED_EXTERNAL: Physical OLT SNMP/API collector is not reachable from this host.',
        ];
    }
}
