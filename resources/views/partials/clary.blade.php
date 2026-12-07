@php
  $claryClinic = \App\Support\Settings::get('clinic_name');
@endphp
<script>
  window.CLARY = {
    endpoint: @json(route('clary.ask')),
    clinic: @json($claryClinic),
    suggestions: [
      'What are your clinic hours?',
      'Is a dentist available today?',
      'What services do you offer?',
      'How much is teeth whitening?',
      'How do I book an appointment?',
      "What's the weather today?"
    ]
  };
</script>
<link href="{{ asset('css/clary.css') }}?v={{ filemtime(public_path('css/clary.css')) }}" rel="stylesheet">

<button id="clary-btn" type="button" title="Chat with Clary" aria-label="Chat with Clary" aria-expanded="false" aria-controls="clary-panel">
  <i class="bi bi-chat-dots-fill clary-icon-open" aria-hidden="true"></i>
  <i class="bi bi-x-lg clary-icon-close" aria-hidden="true"></i>
  <span class="dot" aria-hidden="true"></span>
</button>

<div id="clary-panel" role="dialog" aria-label="Clary chat" aria-hidden="true">
  <div class="clary-head">
    <div class="clary-head-brand">
      <span class="clary-avatar" aria-hidden="true">
        <img src="{{ asset('images/logo-removebg-preview.png') }}" alt="">
      </span>
      <div class="clary-head-text">
        <b>Clary <span class="clary-status-pill">Online</span></b>
        <span>{{ $claryClinic }} · usually replies instantly</span>
      </div>
    </div>
    <button id="clary-close" class="clary-close" type="button" aria-label="Close Clary chat">
      <i class="bi bi-x-lg" aria-hidden="true"></i>
    </button>
  </div>
  <div id="clary-msgs" aria-live="polite"></div>
  <div class="chips" id="clary-chips" aria-label="Suggested questions"></div>
  <div class="clary-input">
    <input id="clary-input" type="text" placeholder="Ask about the clinic…" autocomplete="off">
    <button id="clary-send" type="button" aria-label="Send message">
      <i class="bi bi-send-fill" aria-hidden="true"></i>
      <span>Send</span>
    </button>
  </div>
</div>

<script src="{{ asset('js/clary.js') }}?v={{ filemtime(public_path('js/clary.js')) }}" defer></script>
