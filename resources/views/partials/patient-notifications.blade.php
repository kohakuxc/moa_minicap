@php
    $unreadAlerts = auth()->check() && \Illuminate\Support\Facades\Schema::hasTable('notifications')
        ? auth()->user()->unreadNotifications()->latest()->take(5)->get()
        : collect();
@endphp

@if($unreadAlerts->isNotEmpty())
    <section class="patient-alerts-stack" aria-label="Clinic notifications">
        @if($unreadAlerts->count() > 1)
            <div class="patient-alerts-header">
                <span><i class="bx bx-bell"></i> {{ $unreadAlerts->count() }} new clinic updates</span>
                <form method="POST" action="{{ route('patient.notifications.read-all', [], false) }}">
                    @csrf
                    <button type="submit" class="patient-alert-clear-all">Dismiss all</button>
                </form>
            </div>
        @endif
        @foreach($unreadAlerts as $alert)
            @php
                $data = $alert->data;
                $isCancelled = ($data['status'] ?? '') === 'cancelled';
            @endphp
            <div class="patient-alert-banner {{ $isCancelled ? 'is-cancelled' : 'is-approved' }}" role="status">
                <div class="patient-alert-icon">
                    <i class="bx {{ $isCancelled ? 'bx-calendar-x' : 'bx-calendar-check' }}"></i>
                </div>
                <div class="patient-alert-body">
                    <strong>{{ $data['title'] ?? 'Appointment Update' }}</strong>
                    <p>{{ $data['message'] ?? '' }}</p>
                    @if(!empty($data['reason']))
                        <div class="patient-alert-reason">
                            <span>Reason:</span> {{ $data['reason'] }}
                        </div>
                    @endif
                </div>
                <form method="POST" action="{{ route('patient.notifications.read', $alert->id, false) }}" style="margin: 0;">
                    @csrf
                    <button type="submit" class="patient-alert-dismiss" aria-label="Dismiss notification" title="Dismiss">
                        <i class="bx bx-x"></i>
                    </button>
                </form>
            </div>
        @endforeach
    </section>
@endif
