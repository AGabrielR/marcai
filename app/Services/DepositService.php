<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Enums\BookingChannel;
use App\Enums\OnlinePaymentMode;
use App\Events\QuoteAlert;
use App\Models\Appointment;
use App\Models\Tenant;
use App\Models\User;
use App\Support\BrazilianDate;
use App\Support\DisplayTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DepositService
{
    public const DISK = 'local';

    public const HOURS = [1, 2, 6, 12, 24];

    public const REFUSED_GRACE_HOURS = 2;

    public const MIN_AMOUNT = 1.0;

    public function __construct(
        protected AppointmentService $appointments,
        protected OnlinePaymentService $online,
    ) {}

    public function active(Tenant $tenant): bool
    {
        return (bool) $tenant->manual_deposit_enabled
            && filled($tenant->pix_key)
            && ($tenant->manual_deposit_percent || (float) $tenant->manual_deposit_fixed > 0)
            && $this->online->mode($tenant) === OnlinePaymentMode::Desligado;
    }

    public function amountFor(Appointment $appointment): float
    {
        $tenant = $appointment->tenant;
        $toCharge = $appointment->amountToCharge();

        if ($toCharge <= 0) {
            return 0.0;
        }

        $amount = (float) $tenant->manual_deposit_fixed > 0
            ? min((float) $tenant->manual_deposit_fixed, $toCharge)
            : $toCharge * min(100, (int) $tenant->manual_deposit_percent) / 100;

        return round($amount, 2);
    }

    public function holdIfRequired(Appointment $appointment): Appointment
    {
        $appointment->loadMissing('tenant');
        $tenant = $appointment->tenant;

        if (! $this->active($tenant)
            || $appointment->channel !== BookingChannel::Site
            || $appointment->quote_request_id !== null
            || $appointment->status !== AppointmentStatus::Pendente
            || $appointment->payment_due_at !== null) {
            return $appointment;
        }

        $amount = $this->amountFor($appointment);

        if ($amount < self::MIN_AMOUNT) {
            return $appointment;
        }

        $due = now()->addHours($tenant->manual_deposit_hours ?: 2);
        $start = CarbonImmutable::parse($appointment->scheduled_date->toDateString().' '.$appointment->start_time, $tenant->timezone);

        if ($start->isAfter(now()) && $start->isBefore($due)) {
            $due = $start;
        }

        $appointment->update([
            'deposit_requested' => $amount,
            'deposit_due_at' => $due->copy()->setTimezone(config('app.timezone')),
        ]);

        return $appointment;
    }

    public function state(Appointment $appointment): ?string
    {
        if ($appointment->deposit_requested === null) {
            return null;
        }

        if ((float) ($appointment->deposit_paid ?? 0) > 0) {
            return 'confirmed';
        }

        if ($appointment->status === AppointmentStatus::Cancelado) {
            return 'expired';
        }

        if ($appointment->deposit_sent_at) {
            return 'sent';
        }

        return $appointment->deposit_refused_at ? 'refused' : 'waiting';
    }

    public function publicState(Appointment $appointment): ?array
    {
        $state = $this->state($appointment);

        if ($state === null) {
            return null;
        }

        $tenant = $appointment->tenant;

        return [
            'state' => $state,
            'amount' => (float) $appointment->deposit_requested,
            'pix_key' => in_array($state, ['waiting', 'refused', 'sent'], true) ? $tenant->pix_key : null,
            'pix_name' => in_array($state, ['waiting', 'refused', 'sent'], true) ? ($tenant->pix_name ?: $tenant->name) : null,
            'due_label' => $appointment->deposit_due_at ? $this->label($appointment->deposit_due_at) : null,
        ];
    }

    public function panelState(Appointment $appointment): ?array
    {
        $state = $this->state($appointment);

        if ($state === null) {
            return null;
        }

        return [
            'state' => $state,
            'amount' => (float) $appointment->deposit_requested,
            'due_label' => $appointment->deposit_due_at ? $this->label($appointment->deposit_due_at) : null,
            'sent_label' => $appointment->deposit_sent_at ? BrazilianDate::dateTime($appointment->deposit_sent_at) : null,
            'has_proof' => filled($appointment->deposit_proof_path),
        ];
    }

    public function sendReceipt(Appointment $appointment, UploadedFile $file): Appointment
    {
        if (! in_array($this->state($appointment), ['waiting', 'refused', 'sent'], true)) {
            throw ValidationException::withMessages(['receipt' => 'Este agendamento não está esperando o sinal.']);
        }

        $previous = $appointment->deposit_proof_path;
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'jpg');
        $path = $file->storeAs("deposits/{$appointment->tenant_id}/{$appointment->id}", Str::random(32).'.'.$extension, self::DISK);

        $appointment->forceFill([
            'deposit_proof_path' => $path,
            'deposit_proof_mime' => $file->getMimeType(),
            'deposit_sent_at' => now(),
            'deposit_refused_at' => null,
        ])->save();

        if ($previous && $previous !== $path) {
            Storage::disk(self::DISK)->delete($previous);
        }

        QuoteAlert::dispatch(
            $appointment->tenant,
            $appointment->customer_name.' enviou o comprovante do sinal',
            'Sinal de '.$this->money((float) $appointment->deposit_requested).' · confira no banco e confirme',
            $this->panelUrl($appointment),
        );

        return $appointment->refresh();
    }

    public function confirm(Appointment $appointment, ?User $user): Appointment
    {
        if (! in_array($this->state($appointment), ['waiting', 'refused', 'sent'], true)) {
            throw ValidationException::withMessages(['deposit' => 'Este agendamento não está esperando o sinal.']);
        }

        $this->appointments->update($appointment, [
            'status' => $appointment->status === AppointmentStatus::Pendente ? AppointmentStatus::Confirmado : $appointment->status,
            'deposit_paid' => min((float) $appointment->deposit_requested, (float) $appointment->price),
        ]);

        $appointment->forceFill(['deposit_due_at' => null, 'deposit_refused_at' => null])->save();

        return $appointment->refresh();
    }

    public function refuse(Appointment $appointment): Appointment
    {
        if ($this->state($appointment) !== 'sent') {
            throw ValidationException::withMessages(['deposit' => 'Não há comprovante para conferir neste agendamento.']);
        }

        $grace = now()->addHours(self::REFUSED_GRACE_HOURS);

        $appointment->forceFill([
            'deposit_sent_at' => null,
            'deposit_refused_at' => now(),
            'deposit_due_at' => $appointment->deposit_due_at && $appointment->deposit_due_at->gt($grace) ? $appointment->deposit_due_at : $grace,
        ])->save();

        return $appointment->refresh();
    }

    public function expire(): int
    {
        $expired = 0;

        Appointment::query()
            ->withoutGlobalScope('tenant')
            ->with('tenant')
            ->whereNotNull('deposit_requested')
            ->whereNotNull('deposit_due_at')
            ->where('deposit_due_at', '<=', now())
            ->whereNull('deposit_sent_at')
            ->where(fn ($query) => $query->whereNull('deposit_paid')->orWhere('deposit_paid', '<=', 0))
            ->where('status', AppointmentStatus::Pendente->value)
            ->limit(200)
            ->get()
            ->each(function (Appointment $appointment) use (&$expired) {
                $this->appointments->updateStatus($appointment, AppointmentStatus::Cancelado);
                $appointment->forceFill(['deposit_due_at' => null])->save();

                QuoteAlert::dispatch(
                    $appointment->tenant,
                    'O sinal de '.$appointment->customer_name.' não chegou no prazo',
                    'O horário de '.$appointment->scheduled_date->format('d/m').' às '.substr((string) $appointment->start_time, 0, 5).' voltou a ficar livre.',
                    $this->panelUrl($appointment),
                );

                $expired++;
            });

        return $expired;
    }

    public function forgetProof(Appointment $appointment): void
    {
        if ($appointment->deposit_proof_path) {
            Storage::disk(self::DISK)->delete($appointment->deposit_proof_path);
            $appointment->forceFill(['deposit_proof_path' => null, 'deposit_proof_mime' => null])->saveQuietly();
        }
    }

    public function updateSettings(Tenant $tenant, array $data): Tenant
    {
        $enabled = (bool) ($data['manual_deposit_enabled'] ?? false);
        $fixed = ($data['manual_deposit_type'] ?? 'percent') === 'fixed';

        $tenant->update([
            'manual_deposit_enabled' => $enabled,
            'manual_deposit_percent' => $enabled && ! $fixed ? (int) $data['manual_deposit_percent'] : null,
            'manual_deposit_fixed' => $enabled && $fixed ? round((float) $data['manual_deposit_fixed'], 2) : null,
            'manual_deposit_hours' => (int) ($data['manual_deposit_hours'] ?? 2),
            'pix_key' => filled($data['pix_key'] ?? null) ? trim($data['pix_key']) : $tenant->pix_key,
            'pix_name' => filled($data['pix_name'] ?? null) ? trim($data['pix_name']) : $tenant->pix_name,
        ]);

        return $tenant->refresh();
    }

    public function panelUrl(Appointment $appointment): string
    {
        return '/painel/agendamentos?search='.$appointment->code.'&abrir='.$appointment->id;
    }

    protected function label(\Carbon\CarbonInterface $moment): string
    {
        $local = CarbonImmutable::parse($moment)->setTimezone(DisplayTimezone::current());

        return $local->isToday() ? 'hoje às '.$local->format('H:i') : $local->format('d/m').' às '.$local->format('H:i');
    }

    protected function money(float $value): string
    {
        return 'R$ '.number_format($value, 2, ',', '.');
    }
}
