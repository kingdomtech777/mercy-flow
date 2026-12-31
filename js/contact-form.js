/* Mercy Flow — contact form behaviour
 * Progressive enhancement: the form is a plain HTML form and submits
 * normally when this file is missing or JavaScript is off. When it runs,
 * the page never reloads and the visitor gets an inline result.
 */
(function () {
  'use strict';

  var CONFIG = {
    // Where the form posts. Defaults to Web3Forms, which needs no server, no
    // DNS change and no hosting — just the access key below (or in the
    // access_key field in contact.html). Point this elsewhere to use
    // api/contact.php on 20i or a VPS instead.
    endpoint: 'https://api.web3forms.com/submit',
    // Shown in the fallback and on any error. Confirmed ministry inbox.
    email: 'hello@mercy-flow.com',
    minSeconds: 3
  };

  // The form only posts once a real access key is present. Until then it uses
  // the email fallback, so the site is never left with a dead form.
  var keyField = document.querySelector('input[name="access_key"]');
  if (keyField) {
    var key = (keyField.value || '').trim();
    CONFIG.accessKey = (key && key.indexOf('REPLACE') === -1) ? key : '';
  }

  // Allows a test or staging page to point at a different handler without
  // editing this file: window.MF_FORM_ENDPOINT = 'https://…/contact.php'
  if (typeof window.MF_FORM_ENDPOINT === 'string' && window.MF_FORM_ENDPOINT) {
    CONFIG.endpoint = window.MF_FORM_ENDPOINT;
  }

  var form = document.getElementById('mf-form');
  if (!form) return;

  var statusBox = form.querySelector('.mf-status');
  var submitBtn = form.querySelector('button[type="submit"]');
  var groups = [].slice.call(form.querySelectorAll('.mf-group'));
  var startedAt = Date.now();
  var elapsedField = form.querySelector('input[name="elapsed"]');
  var sourceField = form.querySelector('input[name="source"]');
  if (sourceField) sourceField.value = location.href;

  var SUBJECTS = {
    general: 'website enquiry',
    prayer: 'prayer request',
    testimony: 'testimony',
    bible: 'free Bible request',
    events: 'events and partnership',
    prayerwarriors: 'Prayer Warriors'
  };

  /* ---------- which fields to show for the chosen reason ---------- */
  function currentReason() {
    var checked = form.querySelector('input[name="reason"]:checked');
    return checked ? checked.value : 'general';
  }

  function showGroupFor(reason) {
    var any = false;
    groups.forEach(function (group) {
      var reasons = (group.getAttribute('data-reason') || '').split(/\s+/);
      var show = reasons.indexOf(reason) !== -1;
      group.hidden = !show;
      // stop hidden fields taking part in validation or being tabbed into
      [].slice.call(group.querySelectorAll('input, textarea')).forEach(function (field) {
        field.disabled = !show;
      });
      if (show) any = true;
    });
    return any;
  }

  function applyReason() {
    var reason = currentReason();
    showGroupFor(reason);
    // keep the deep link (?id=prayer) in step so a shared link still works
    try {
      history.replaceState({}, '', location.pathname + '?id=' + encodeURIComponent(reason));
    } catch (e) { /* not important */ }
  }

  form.addEventListener('change', function (event) {
    if (event.target.name === 'reason') applyReason();
  });

  /* ---------- validation ---------- */
  function setError(field, message) {
    var holder = field.closest('.mf-field') || field.parentNode;
    var slot = holder.querySelector('.mf-error');
    holder.classList.toggle('has-error', !!message);
    field.setAttribute('aria-invalid', message ? 'true' : 'false');
    if (slot) {
      slot.textContent = message || '';
      slot.hidden = !message;
    }
  }

  function clearErrors() {
    [].slice.call(form.querySelectorAll('.mf-error')).forEach(function (slot) {
      slot.textContent = '';
      slot.hidden = true;
    });
    [].slice.call(form.querySelectorAll('.has-error')).forEach(function (el) {
      el.classList.remove('has-error');
    });
    [].slice.call(form.querySelectorAll('[aria-invalid]')).forEach(function (el) {
      el.removeAttribute('aria-invalid');
    });
  }

  function validate() {
    var errors = {};
    var reason = currentReason();
    var name = form.elements.name;
    var email = form.elements.email;
    var consent = form.elements.consent;

    if (!name.value.trim() || name.value.trim().length < 2) {
      errors.name = 'Please tell us your name.';
    }
    if (!email.value.trim() || !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email.value.trim())) {
      errors.email = 'Please enter an email address we can reply to.';
    }

    function need(fieldName, min, message) {
      var field = form.elements[fieldName];
      if (field && !field.disabled && field.value.trim().length < min) {
        errors[fieldName] = message;
      }
    }

    if (reason === 'prayer') need('prayer', 5, 'Please tell us how we can pray.');
    else if (reason === 'testimony') need('testimony', 10, 'Please tell us a little of what God has done.');
    else if (reason === 'bible') {
      need('address', 10, 'Please give a postal address we can send the Bible to.');
      need('postcode', 3, 'Please give your postcode.');
    } else need('message', 5, 'Please tell us how we can help.');

    if (!consent.checked) {
      errors.consent = 'Please confirm we may store your message so we can reply.';
    }

    clearErrors();
    var firstBad = null;
    Object.keys(errors).forEach(function (fieldName) {
      var field = form.elements[fieldName];
      if (!field) return;
      setError(field, errors[fieldName]);
      if (!firstBad) firstBad = field;
    });
    if (firstBad) firstBad.focus();
    return Object.keys(errors).length === 0;
  }

  /* ---------- status messages ---------- */
  function setStatus(kind, message, html) {
    if (!statusBox) return;
    statusBox.className = 'mf-status ' + (kind ? 'is-' + kind : '');
    statusBox.innerHTML = html || '';
    if (message) statusBox.appendChild(document.createTextNode(message));
    statusBox.hidden = false;
  }

  function busy(state) {
    if (!submitBtn) return;
    submitBtn.disabled = state;
    submitBtn.textContent = state ? 'Sending…' : (submitBtn.getAttribute('data-label') || 'Send your message');
  }

  /* ---------- fallback: hand the message to the visitor's email app ---------- */
  function mailtoFallback(payload, intro) {
    var lines = ['Name: ' + payload.name, 'Email: ' + payload.email, '', payload.body || ''];
    var subject = 'Mercy Flow website: ' + payload.reason;
    var href = 'mailto:' + CONFIG.email +
      '?subject=' + encodeURIComponent(subject) +
      '&body=' + encodeURIComponent(lines.join('\n'));

    setStatus('info', intro || 'We have prepared your message in your email app — press send there to deliver it. If nothing opened, use the button below, or write to ');

    var address = document.createElement('strong');
    address.textContent = CONFIG.email;
    statusBox.appendChild(address);
    statusBox.appendChild(document.createTextNode('.'));

    var row = document.createElement('p');
    row.className = 'mf-status-actions';
    var link = document.createElement('a');
    link.href = href;
    link.className = 'btn primary';
    link.textContent = 'Open my email app';
    row.appendChild(link);
    statusBox.appendChild(row);

    // Open the visitor's mail client straight away, but leave the button in place
    // for anyone whose browser has no mail handler configured.
    try { window.location.href = href; } catch (e) { /* the button is the fallback */ }
  }

  /* ---------- submit ---------- */
  form.addEventListener('submit', function (event) {
    // Always stop the browser's own submission: this handler owns it from here,
    // including the case where validation fails.
    event.preventDefault();
    if (elapsedField) elapsedField.value = String(Math.round((Date.now() - startedAt) / 1000));
    if (!validate()) {
      setStatus('error', 'Please check the highlighted fields and try again.');
      return;
    }

    var reason = currentReason();
    var body = (form.elements.prayer && !form.elements.prayer.disabled ? form.elements.prayer.value
      : form.elements.testimony && !form.elements.testimony.disabled ? form.elements.testimony.value
      : form.elements.message ? form.elements.message.value : '');

    if (!CONFIG.endpoint || !CONFIG.accessKey) {
      mailtoFallback({ name: form.elements.name.value.trim(), email: form.elements.email.value.trim(), body: body, reason: reason });
      return;
    }

    // Give the notification a subject that names the reason, so the inbox shows
    // what kind of message arrived before it is opened.
    if (form.elements.subject) {
      form.elements.subject.value = 'Mercy Flow: ' + SUBJECTS[reason];
    }

    // If the network or the form service refuses, the same message is handed to
    // the visitor's email app rather than being lost. This is the guarantee that
    // the old Google embed never gave: a failure still reaches a human.
    var payload = {
      name: form.elements.name.value.trim(),
      email: form.elements.email.value.trim(),
      body: body,
      reason: reason
    };
    busy(true);
    setStatus('', '');

    fetch(CONFIG.endpoint, {
      method: 'POST',
      headers: { 'Accept': 'application/json' },
      body: new FormData(form)
    }).then(function (response) {
      return response.json().catch(function () { return {}; }).then(function (data) {
        return { ok: response.ok, status: response.status, data: data };
      });
    }).then(function (result) {
      busy(false);
      if (result.ok && (!result.data || result.data.success !== false)) {
        var success = document.createElement('div');
        success.className = 'mf-success';
        var heading = document.createElement('h3');
        heading.textContent = 'Thank you — your message has been sent.';
        var copy = document.createElement('p');
        copy.textContent = (result.data && result.data.message) || 'Someone from the team will be in touch.';
        success.appendChild(heading);
        success.appendChild(copy);
        form.parentNode.replaceChild(success, form);
        success.setAttribute('tabindex', '-1');
        success.focus();
        return;
      }
      if (result.data && result.data.errors) {
        Object.keys(result.data.errors).forEach(function (fieldName) {
          var field = form.elements[fieldName];
          if (field) setError(field, result.data.errors[fieldName]);
        });
      }
      // A refusal still reaches a human: prepare the message for their mail app.
      mailtoFallback(payload, 'Our form service could not take your message just now, so we have written it into your email app instead — press send there, or write to ');
    }).catch(function () {
      busy(false);
      mailtoFallback(payload, 'We could not reach our form service, so we have written your message into your email app instead — press send there, or write to ');
    });
  });

  /* ---------- start from ?id= in the address bar ---------- */
  var wanted = (new URLSearchParams(location.search).get('id') || '').toLowerCase();
  var match = form.querySelector('input[name="reason"][value="' + wanted.replace(/[^a-z]/g, '') + '"]');
  if (match) match.checked = true;
  applyReason();

  /* ---------- returning from a no-JavaScript submission ---------- */
  if (new URLSearchParams(location.search).get('sent') === '1') {
    var done = document.createElement('div');
    done.className = 'mf-success';
    var doneHeading = document.createElement('h3');
    doneHeading.textContent = 'Thank you — your message has been sent.';
    var doneCopy = document.createElement('p');
    doneCopy.textContent = 'Someone from the team will reply as soon as we can.';
    done.appendChild(doneHeading);
    done.appendChild(doneCopy);
    var holder = form.parentNode;
    holder.replaceChild(done, form);
    done.setAttribute('tabindex', '-1');
    done.focus();
    try { history.replaceState({}, '', location.pathname); } catch (e) { /* not important */ }
  }
})();
