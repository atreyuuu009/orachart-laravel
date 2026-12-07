/* ------------------------------------------------------------------
 * CLARY — patient/guest-facing clinic assistant widget.
 * Talks to POST /clary/ask (ClaryController) which answers only
 * dental/clinic questions from live clinic data.
 * Config is injected by partials/clary.blade.php as window.CLARY.
 * ------------------------------------------------------------------ */
(function () {
  'use strict';

  var cfg = window.CLARY || {};
  var endpoint = cfg.endpoint || '/clary/ask';
  var clinicName = cfg.clinic || 'our dental clinic';

  var msgs = document.getElementById('clary-msgs');
  var input = document.getElementById('clary-input');
  var panel = document.getElementById('clary-panel');
  var sendBtn = document.getElementById('clary-send');
  var toggleBtn = document.getElementById('clary-btn');
  var closeBtn = document.getElementById('clary-close');
  if (!msgs || !input || !panel || !sendBtn || !toggleBtn) return;

  var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

  function addMsg(text, who) {
    var d = document.createElement('div');
    d.className = 'msg ' + who;
    d.textContent = text;
    msgs.appendChild(d);
    msgs.scrollTop = msgs.scrollHeight;
    return d;
  }

  function botSay(text, done) {
    var t = document.createElement('div');
    t.className = 'msg typing';
    t.innerHTML = '<i></i><i></i><i></i>';
    msgs.appendChild(t);
    msgs.scrollTop = msgs.scrollHeight;
    setTimeout(function () {
      t.remove();
      addMsg(text, 'bot');
      if (done) done();
    }, 500 + Math.random() * 400);
  }

  function ask(text) {
    var t = document.createElement('div');
    t.className = 'msg typing';
    t.innerHTML = '<i></i><i></i><i></i>';
    msgs.appendChild(t);
    msgs.scrollTop = msgs.scrollHeight;

    fetch(endpoint, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-TOKEN': csrf,
        'X-Requested-With': 'XMLHttpRequest'
      },
      body: JSON.stringify({ message: text })
    })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        t.remove();
        addMsg(data.reply || "Sorry, I didn't catch that. Please try again.", 'bot');
        if (data.logged) {
          var note = document.createElement('div');
          note.className = 'msg sys';
          note.textContent = 'logged for admin review: "' + text.slice(0, 60) + '"';
          msgs.appendChild(note);
          msgs.scrollTop = msgs.scrollHeight;
        }
      })
      .catch(function () {
        t.remove();
        botSay("I'm having trouble connecting right now. Please try again in a moment, or call the clinic directly.");
      });
  }

  function send() {
    var v = input.value.trim();
    if (!v) return;
    input.value = '';
    addMsg(v, 'user');
    ask(v);
  }

  sendBtn.addEventListener('click', send);
  input.addEventListener('keydown', function (e) { if (e.key === 'Enter') send(); });

  function setOpen(open) {
    panel.classList.toggle('open', open);
    panel.setAttribute('aria-hidden', open ? 'false' : 'true');
    toggleBtn.classList.toggle('is-open', open);
    toggleBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (open) {
      if (!msgs.children.length) {
        botSay("Hello! I'm Clary, your assistant at " + clinicName + ". How can I help you today?");
      }
      input.focus();
    }
  }

  toggleBtn.addEventListener('click', function () {
    setOpen(!panel.classList.contains('open'));
  });

  if (closeBtn) {
    closeBtn.addEventListener('click', function () {
      setOpen(false);
      toggleBtn.focus();
    });
  }

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && panel.classList.contains('open')) {
      setOpen(false);
      toggleBtn.focus();
    }
  });

  var suggestions = cfg.suggestions || [
    'What are your clinic hours?',
    'Is a dentist available today?',
    'What services do you offer?',
    'How much is teeth whitening?',
    'How do I book an appointment?',
    "What's the weather today?"
  ];

  var chips = document.getElementById('clary-chips');
  if (chips) {
    suggestions.forEach(function (s) {
      var b = document.createElement('button');
      b.type = 'button';
      b.textContent = s;
      b.addEventListener('click', function () { input.value = s; send(); });
      chips.appendChild(b);
    });
  }
})();
