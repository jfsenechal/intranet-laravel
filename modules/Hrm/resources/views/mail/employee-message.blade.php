@component('hrm::mail.telework._layout', ['title' => $title, 'logo' => $logo, 'message' => $message ?? null])
    {!! $content !!}

    <p style="margin-top: 24px; color: #94a3b8; font-size: 13px;">
        Envoyé par {{ $resolvedSender?->name }}
    </p>
@endcomponent
