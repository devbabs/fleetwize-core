<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Geofence Breach Alert</title>
</head>
<body style="margin: 0; padding: 0; background-color: #f1f5f9; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color: #1e293b; line-height: 1.5;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color: #f1f5f9; padding: 32px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="600" cellspacing="0" cellpadding="0" border="0" style="max-width: 600px; width: 100%; background-color: #ffffff; border-radius: 8px; overflow: hidden; border: 1px solid #e2e8f0;">
                    <!-- Header -->
                    <tr>
                        <td style="background-color: #0f172a; padding: 24px 32px; border-bottom: 4px solid #dc2626;">
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
                                <tr>
                                    <td style="vertical-align: middle;">
                                        <div style="font-size: 18px; font-weight: 700; color: #ffffff; letter-spacing: -0.01em;">
                                            {{ $companyName }}
                                        </div>
                                        <div style="font-size: 12px; color: #94a3b8; margin-top: 2px;">
                                            Geofence Security Alert
                                        </div>
                                    </td>
                                    <td align="right" style="vertical-align: middle;">
                                        <span style="display: inline-block; padding: 4px 10px; border-radius: 9999px; font-size: 11px; font-weight: 700; background-color: #fee2e2; color: #b91c1c; letter-spacing: 0.03em;">
                                            GEOFENCE BREACH
                                        </span>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Body -->
                    <tr>
                        <td style="padding: 28px 32px;">
                            <p style="margin: 0 0 12px 0; font-size: 15px; color: #0f172a; font-weight: 600;">
                                {{ $breachSummary }}
                            </p>

                            <p style="margin: 0 0 20px 0; font-size: 14px; color: #334155;">
                                Vehicle <strong>{{ $plate }}</strong> triggered a breach on geofence
                                <strong>{{ $geofenceName }}</strong> at <strong>{{ $eventTime }}</strong>.
                            </p>

                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="border: 1px solid #e2e8f0; border-radius: 6px; border-collapse: separate; overflow: hidden; margin-bottom: 24px;">
                                <tr>
                                    <td colspan="2" style="background-color: #f8fafc; padding: 10px 16px; border-bottom: 1px solid #e2e8f0; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: #475569;">
                                        Breach Details
                                    </td>
                                </tr>
                                <tr>
                                    <td style="padding: 10px 16px; border-bottom: 1px solid #f1f5f9; font-size: 13px; color: #64748b; width: 38%;">
                                        Vehicle
                                    </td>
                                    <td style="padding: 10px 16px; border-bottom: 1px solid #f1f5f9; font-size: 13px; color: #0f172a; font-weight: 600;">
                                        {{ $plate }}
                                        @if ($vehicleLabel !== '—')
                                            <span style="font-weight: 400; color: #64748b;">({{ $vehicleLabel }})</span>
                                        @endif
                                    </td>
                                </tr>
                                <tr>
                                    <td style="padding: 10px 16px; border-bottom: 1px solid #f1f5f9; font-size: 13px; color: #64748b;">
                                        Geofence
                                    </td>
                                    <td style="padding: 10px 16px; border-bottom: 1px solid #f1f5f9; font-size: 13px; color: #0f172a; font-weight: 600;">
                                        {{ $geofenceName }}
                                    </td>
                                </tr>
                                <tr>
                                    <td style="padding: 10px 16px; border-bottom: 1px solid #f1f5f9; font-size: 13px; color: #64748b;">
                                        Rule Triggered
                                    </td>
                                    <td style="padding: 10px 16px; border-bottom: 1px solid #f1f5f9; font-size: 13px; color: #0f172a;">
                                        {{ $ruleDetails }}
                                    </td>
                                </tr>
                                <tr>
                                    <td style="padding: 10px 16px; border-bottom: 1px solid #f1f5f9; font-size: 13px; color: #64748b;">
                                        Time
                                    </td>
                                    <td style="padding: 10px 16px; border-bottom: 1px solid #f1f5f9; font-size: 13px; color: #0f172a;">
                                        {{ $eventTime }}
                                    </td>
                                </tr>
                                <tr>
                                    <td style="padding: 10px 16px; font-size: 13px; color: #64748b;">
                                        Coordinates
                                    </td>
                                    <td style="padding: 10px 16px; font-size: 13px; color: #0f172a;">
                                        {{ $coordinates }}
                                        @if ($mapUrl)
                                            &bull; <a href="{{ $mapUrl }}" target="_blank" style="color: #0284c7; text-decoration: none; font-weight: 600;">Open Map Pin</a>
                                        @endif
                                    </td>
                                </tr>
                            </table>

                            <table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin: 0 auto 20px auto;">
                                <tr>
                                    <td align="center" style="border-radius: 6px; background-color: #0f172a; padding-right: 0;">
                                        <a href="{{ $vehicleUrl }}" target="_blank" style="display: inline-block; padding: 12px 24px; font-size: 13px; font-weight: 600; color: #ffffff; text-decoration: none; border-radius: 6px;">
                                            View Vehicle &amp; Trip History
                                        </a>
                                    </td>
                                </tr>
                            </table>

                            <p style="margin: 0; font-size: 12px; color: #64748b; text-align: center;">
                                <a href="{{ $alarmsUrl }}" target="_blank" style="color: #475569; text-decoration: underline;">
                                    Acknowledge or review this breach in Alarms &amp; Alerts
                                </a>
                            </p>
                        </td>
                    </tr>

                    <!-- Footer -->
                    <tr>
                        <td style="background-color: #f8fafc; padding: 16px 32px; border-top: 1px solid #e2e8f0; text-align: center; font-size: 11px; color: #94a3b8;">
                            Sent automatically by <strong>Fleetwize Enterprise Telematics</strong> &bull; {{ $companyName }}<br>
                            You are receiving this because email notifications are enabled on the <strong>{{ $geofenceName }}</strong> geofence.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>