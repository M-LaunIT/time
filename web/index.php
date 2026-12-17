<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
$assetVersion = (string)max(filemtime(__DIR__ . '/assets/app.js'), filemtime(__DIR__ . '/assets/style.css'));
?><!doctype html>
<html lang="de">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#17273f">
  <meta name="robots" content="noindex, nofollow">
  <meta name="color-scheme" content="light">
  <title>LAUN IT · Zeit</title>
  <link rel="icon" href="assets/icon.svg" type="image/svg+xml">
  <link rel="apple-touch-icon" href="assets/icon.svg">
  <link rel="stylesheet" href="assets/style.css?v=<?= htmlspecialchars($assetVersion) ?>">
  <script src="assets/app.js?v=<?= htmlspecialchars($assetVersion) ?>" defer></script>
</head>
<body>
<svg class="icon-sprite" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><defs>
  <symbol id="i-clock" viewBox="0 0 24 24"><circle cx="12" cy="12" r="8.5"/><path d="M12 7v5l3 2"/></symbol>
  <symbol id="i-list" viewBox="0 0 24 24"><rect x="4" y="4" width="16" height="16" rx="3"/><path d="M8 9h8M8 13h8M8 17h4"/></symbol>
  <symbol id="i-users" viewBox="0 0 24 24"><circle cx="9" cy="8" r="3"/><path d="M3 20v-2a6 6 0 0 1 12 0v2M16 5a3 3 0 0 1 0 6M18 14a5 5 0 0 1 3 4v2"/></symbol>
  <symbol id="i-settings" viewBox="0 0 24 24"><path d="m9 3-.8 2.3-2.4.3-1.6 2.8 1 2.2-1 2.2 1.6 2.8 2.4.3L9 18h3l.8-2.1 2.4-.3 1.6-2.8-1-2.2 1-2.2-1.6-2.8-2.4-.3L12 3Z" transform="translate(1 1)"/><circle cx="11.5" cy="11.5" r="2.5"/></symbol>
  <symbol id="i-plus" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></symbol>
  <symbol id="i-play" viewBox="0 0 24 24"><path d="m8 5 11 7-11 7Z"/></symbol>
  <symbol id="i-stop" viewBox="0 0 24 24"><rect x="6" y="6" width="12" height="12" rx="2"/></symbol>
  <symbol id="i-edit" viewBox="0 0 24 24"><path d="m15 4 5 5M4 20l5-1 12-12-5-5L4 14Z"/></symbol>
  <symbol id="i-archive" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="4" rx="1"/><path d="M5 8v12h14V8M9 12h6"/></symbol>
  <symbol id="i-trash" viewBox="0 0 24 24"><path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/></symbol>
  <symbol id="i-close" viewBox="0 0 24 24"><path d="m6 6 12 12M6 18 18 6"/></symbol>
  <symbol id="i-download" viewBox="0 0 24 24"><path d="M12 3v12m-5-5 5 5 5-5M4 15v6h16v-6"/></symbol>
  <symbol id="i-arrow" viewBox="0 0 24 24"><path d="M5 12h14m-5-5 5 5-5 5"/></symbol>
  <symbol id="i-logout" viewBox="0 0 24 24"><path d="M9 4H4v16h5M9 12h12m-5-5 5 5-5 5"/></symbol>
  <symbol id="i-check" viewBox="0 0 24 24"><path d="m5 12 4 4L19 6"/></symbol>
  <symbol id="i-lock" viewBox="0 0 24 24"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3M12 14v3"/></symbol>
  <symbol id="i-calendar" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4M17 3v4M3 11h18M8 15h2M14 15h2"/></symbol>
  <symbol id="i-search" viewBox="0 0 24 24"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></symbol>
  <symbol id="i-folder" viewBox="0 0 24 24"><path d="M3 7V4h7l3 3h8v13H3Z"/></symbol>
  <symbol id="i-refresh" viewBox="0 0 24 24"><path d="M20 5v6h-6M4 19v-6h6M5 8a8 8 0 0 1 14-3M19 16a8 8 0 0 1-14 3"/></symbol>
</defs></svg>

<div id="loading" class="loading-screen"><div class="brand">LAUN<span>IT</span><em>ZEIT</em></div><span class="spinner" aria-label="Wird geladen"></span></div>

<main id="auth-view" class="auth-layout" hidden>
  <aside class="auth-story">
    <a class="brand brand-light" href="./">LAUN<span>IT</span><em>ZEIT</em></a>
    <div class="auth-story-content"><span class="eyebrow">RAUM FÜR DEINE ARBEIT</span><h1>Deine Projekte. <br>Deine Zeit.</h1><p>Alles an einem Ort. Vom ersten Handgriff bis zum fertigen Kundenprojekt.</p><div class="clock-art" aria-hidden="true"><div class="clock-face"><span class="clock-hand hour"></span><span class="clock-hand minute"></span><span class="clock-center"></span></div><span class="clock-caption"><span class="status-dot"></span>Dein Arbeitstag im Blick</span></div></div>
    <span class="auth-footer">LAUN IT · Persönliche Zeiterfassung</span>
  </aside>
  <section class="auth-panel">
    <div class="auth-box">
      <div class="auth-icon"><svg class="icon"><use href="#i-lock"/></svg></div>
      <p class="eyebrow">DEIN PERSÖNLICHER BEREICH</p>
      <h2 id="auth-title">Willkommen zurück.</h2>
      <p id="auth-intro" class="muted">Melde dich an und behalte deine Zeiten im Blick.</p>
      <form id="login-form" class="stack" hidden>
        <label>Benutzername<input name="username" autocomplete="username" required maxlength="80" autocapitalize="none" spellcheck="false"></label>
        <label>Passwort<input name="password" type="password" autocomplete="current-password" required></label>
        <div class="form-error" role="alert" hidden></div>
        <button class="button primary full" type="submit">Anmelden<svg class="icon"><use href="#i-arrow"/></svg></button>
      </form>
      <form id="setup-form" class="stack" hidden>
        <label id="setup-key-field">Einrichtungscode<input name="setup_key" type="password" autocomplete="off" required maxlength="128"><small>Den einmaligen Code findest du in deinen Einrichtungsunterlagen.</small></label>
        <label>Dein Name<input name="display_name" autocomplete="name" required maxlength="100" value="Martin"></label>
        <label>Benutzername<input name="username" autocomplete="username" required minlength="3" maxlength="80" value="martin" autocapitalize="none" spellcheck="false"></label>
        <label>Passwort<input name="password" type="password" autocomplete="new-password" required minlength="12" maxlength="72"><small>Mindestens 12 Zeichen.</small></label>
        <label>Passwort wiederholen<input name="password_repeat" type="password" autocomplete="new-password" required minlength="12" maxlength="72"></label>
        <div class="form-error" role="alert" hidden></div>
        <button class="button primary full" type="submit">Zugang einrichten<svg class="icon"><use href="#i-arrow"/></svg></button>
      </form>
      <p class="auth-security"><svg class="icon"><use href="#i-lock"/></svg>Deine Zeiten sind nur für dich sichtbar.</p>
    </div>
  </section>
</main>

<div id="app-view" hidden>
  <aside class="sidebar">
    <a class="brand brand-light" href="./" aria-label="LAUN IT Zeit, Startseite">LAUN<span>IT</span><em>ZEIT</em></a>
    <div class="sidebar-caption">DEIN ARBEITSPLATZ</div>
    <nav class="main-nav" aria-label="Hauptnavigation">
      <button class="nav-item active" data-view="times" aria-current="page"><svg class="icon"><use href="#i-clock"/></svg><span>Zeiterfassung</span></button>
      <button class="nav-item" data-view="clients"><svg class="icon"><use href="#i-users"/></svg><span>Kunden & Projekte</span></button>
      <button class="nav-item" data-view="people"><svg class="icon"><use href="#i-users"/></svg><span>Personen</span></button>
      <button class="nav-item" data-view="settings"><svg class="icon"><use href="#i-settings"/></svg><span>Einstellungen</span></button>
    </nav>
    <div class="sidebar-bottom"><div class="sidebar-note"><svg class="icon"><use href="#i-check"/></svg><span>Ein guter Tag beginnt<br>mit einem Überblick.</span></div><div class="profile"><span id="user-initial" class="avatar">M</span><div><strong id="user-name">Martin</strong><small>Persönlicher Zugang</small></div><button id="logout" class="icon-button" aria-label="Abmelden" title="Abmelden"><svg class="icon"><use href="#i-logout"/></svg></button></div></div>
  </aside>

  <main class="workspace">
    <div id="connection-banner" class="connection-banner" role="status" hidden>Verbindung unterbrochen. Deine bereits gespeicherten Zeiten bleiben erhalten. <button id="reconnect" type="button">Erneut verbinden</button></div>
    <section id="times-view" class="page-section">
      <header class="page-header"><div><p class="eyebrow" id="today-label">DEIN TAG IM BLICK</p><h1>Zeiterfassung<span class="heading-dot">.</span></h1><p class="page-description">Konzentriert arbeiten. Zeiten einfach festhalten.</p></div><button id="new-entry" class="button primary"><svg class="icon"><use href="#i-plus"/></svg>Zeit nachtragen</button></header>

      <div class="stats-grid" aria-label="Zeitübersicht">
        <article class="stat-card"><span class="stat-icon blue"><svg class="icon"><use href="#i-clock"/></svg></span><div><span class="stat-label">Heute</span><strong id="stat-today">0:00 <small>Std.</small></strong></div><span class="stat-detail">Gespeichert · alle Personen</span></article>
        <article class="stat-card"><span class="stat-icon violet"><svg class="icon"><use href="#i-calendar"/></svg></span><div><span class="stat-label">Diese Woche</span><strong id="stat-week">0:00 <small>Std.</small></strong></div><span class="stat-detail">Montag bis Sonntag</span></article>
        <article class="stat-card"><span class="stat-icon teal"><svg class="icon"><use href="#i-list"/></svg></span><div><span class="stat-label">Dieser Monat</span><strong id="stat-month">0:00 <small>Std.</small></strong></div><span class="stat-detail" id="stat-month-label">Erfasste Zeit</span></article>
      </div>

      <section class="timer-card" aria-labelledby="timer-heading">
        <div class="timer-top"><div><div class="timer-label"><span id="timer-dot" class="status-dot idle"></span><h2 id="timer-heading">Stoppuhr</h2><span id="timer-status" class="timer-badge">BEREIT</span></div><p id="timer-hint">Kunde auswählen und loslegen.</p></div><div class="timer-clock" id="timer-clock" role="timer" aria-label="Verstrichene Zeit">00:00<span>:00</span></div></div>
        <form id="timer-form" class="timer-fields">
          <fieldset class="person-multi timer-person"><legend>Personen</legend><details id="timer-people" class="person-picker"><summary>Ich</summary><div class="person-options"></div></details></fieldset>
          <label class="timer-client">Kunde<select id="timer-client" name="client_id" required><option value="">Kunden auswählen</option></select></label>
          <label class="timer-project">Projekt / Thema <span class="optional">optional</span><select id="timer-project" name="project_id"><option value="">Ohne Projekt</option></select></label>
          <label class="timer-description">Tätigkeit <span class="optional">optional</span><input id="timer-description" name="description" placeholder="Woran arbeitest du?" maxlength="2000"></label>
          <button id="timer-action" class="button timer-button" type="submit"><svg class="icon"><use href="#i-play"/></svg><span>Starten</span></button>
          <div class="form-error" role="alert" hidden></div>
        </form>
        <div id="timer-onboarding" class="timer-onboarding" hidden>Lege deinen ersten Kunden an, um loszulegen.<button id="timer-add-client" class="text-button">Kunde anlegen<svg class="icon"><use href="#i-arrow"/></svg></button></div>
      </section>

      <section class="entries-panel panel" aria-labelledby="entries-title">
        <div class="panel-heading"><div class="title-inline"><h2 id="entries-title">Deine Zeiten</h2><span id="entry-count" class="count-badge">0</span></div><button id="export-csv" class="button subtle small"><svg class="icon"><use href="#i-download"/></svg><span>CSV exportieren</span></button></div>
        <form id="filter-form" class="filters" aria-label="Zeiten filtern">
          <label class="filter-preset"><span>Zeitraum</span><select id="period" name="period"><option value="month">Dieser Monat</option><option value="last-month">Letzter Monat</option><option value="week">Diese Woche</option><option value="today">Heute</option><option value="custom">Eigener Zeitraum</option></select></label>
          <label><span>Von</span><input id="filter-from" name="from" type="date" min="2000-01-01" max="2100-12-31" required></label>
          <label><span>Bis</span><input id="filter-to" name="to" type="date" min="2000-01-01" max="2100-12-31" required></label>
          <label class="filter-client"><span>Kunde</span><select id="filter-client" name="client_id"><option value="">Alle Kunden</option></select></label>
          <label class="filter-person"><span>Person</span><select id="filter-person" name="person_id"><option value="">Alle Personen</option></select></label>
          <label class="search-label"><span>Suchen</span><div class="search-input"><svg class="icon"><use href="#i-search"/></svg><input id="filter-search" name="search" type="search" placeholder="Tätigkeit, Projekt …" maxlength="200"></div></label>
        </form>
        <div id="list-error" class="list-error" role="alert" hidden></div>
        <div class="table-wrap"><table class="entries-table"><thead><tr><th>Datum</th><th>Kunde & Person</th><th>Tätigkeit</th><th>Zeitraum</th><th class="align-right">Dauer</th><th><span class="sr-only">Aktionen</span></th></tr></thead><tbody id="entries-body"></tbody></table></div>
        <div id="entries-empty" class="empty-state" hidden><span class="empty-icon"><svg class="icon"><use href="#i-list"/></svg></span><h3>Noch keine Zeiten erfasst</h3><p>Starte die Stoppuhr oder trage deine erste Zeit nach.</p><button id="empty-add" class="button subtle"><svg class="icon"><use href="#i-plus"/></svg>Erste Zeit erfassen</button></div>
        <div class="entries-footer"><span id="list-caption">0 Einträge</span><div id="pagination" class="pagination" hidden><button id="previous-page" class="icon-button" aria-label="Vorherige Seite">←</button><span id="page-label">1 / 1</span><button id="next-page" class="icon-button" aria-label="Nächste Seite">→</button></div><div class="list-total"><span>Gesamt im Zeitraum</span><strong id="list-total">0:00 <small>Std.</small></strong></div></div>
      </section>
      <p class="page-footnote"><svg class="icon"><use href="#i-lock"/></svg>Deine Zeiten werden zentral gespeichert und sind auf deinen Geräten verfügbar.</p>
    </section>

    <section id="clients-view" class="page-section" hidden>
      <header class="page-header"><div><p class="eyebrow">GUT ORGANISIERT</p><h1>Kunden & Projekte<span class="heading-dot">.</span></h1><p class="page-description">Ein klarer Platz für jeden Auftrag.</p></div><button id="new-client" class="button primary"><svg class="icon"><use href="#i-plus"/></svg>Kunde anlegen</button></header>
      <div class="client-toolbar"><span id="client-count" class="muted"></span><label class="checkbox-label"><input id="show-archived" type="checkbox">Archivierte anzeigen</label></div>
      <div id="clients-grid" class="clients-grid"></div>
      <div id="clients-empty" class="empty-state panel" hidden><span class="empty-icon"><svg class="icon"><use href="#i-users"/></svg></span><h3>Dein erster Kunde wartet</h3><p>Lege einen Kunden an. Projekte und Themen kannst du jederzeit ergänzen.</p><button id="client-empty-add" class="button primary"><svg class="icon"><use href="#i-plus"/></svg>Kunde anlegen</button></div>
    </section>

    <section id="people-view" class="page-section" hidden>
      <header class="page-header"><div><p class="eyebrow">ZUSAMMEN ARBEITEN</p><h1>Personen<span class="heading-dot">.</span></h1><p class="page-description">Zeiten für Kollegen und Partner erfassen.</p></div><button id="new-person" class="button primary"><svg class="icon"><use href="#i-plus"/></svg>Person anlegen</button></header>
      <p class="info-box people-info">Unter „Ich“ erfasst du deine eigenen Zeiten. Lege hier die Kollegen und Partner an, deren Zeiten du zusätzlich verwalten möchtest.</p>
      <div class="client-toolbar"><span id="person-count" class="muted"></span><label class="checkbox-label"><input id="show-archived-people" type="checkbox">Archivierte anzeigen</label></div>
      <div id="people-grid" class="clients-grid"></div>
      <div id="people-empty" class="empty-state panel" hidden><span class="empty-icon"><svg class="icon"><use href="#i-users"/></svg></span><h3>Mit wem arbeitest du zusammen?</h3><p>Lege Kollegen oder Partner an und ordne ihnen Zeitbuchungen zu.</p><button id="person-empty-add" class="button primary"><svg class="icon"><use href="#i-plus"/></svg>Person anlegen</button></div>
    </section>

    <section id="settings-view" class="page-section" hidden>
      <header class="page-header"><div><p class="eyebrow">DEIN PERSÖNLICHER BEREICH</p><h1>Einstellungen<span class="heading-dot">.</span></h1><p class="page-description">Dein Zugang zu deinen Zeiten.</p></div></header>
      <div class="settings-grid"><section class="panel settings-panel"><h2>Dein Zugang</h2><dl class="account-info"><div><dt>Name</dt><dd id="account-name"></dd></div><div><dt>Benutzername</dt><dd id="account-username"></dd></div><div><dt>Zeitzone</dt><dd>Deutschland · Europe/Berlin</dd></div></dl><p class="muted">Das Passwort gilt für alle deine Geräte. Nach einer Änderung meldest du dich auf anderen Geräten erneut an.</p><button id="logout-settings" class="text-button" type="button"><svg class="icon"><use href="#i-logout"/></svg>Auf diesem Gerät abmelden</button></section><section class="panel settings-panel"><h2>Passwort ändern</h2><form id="password-form" class="stack"><label>Bisheriges Passwort<input name="current_password" type="password" autocomplete="current-password" required></label><label>Neues Passwort<input name="new_password" type="password" autocomplete="new-password" required minlength="12" maxlength="72"><small>Mindestens 12 Zeichen.</small></label><label>Neues Passwort wiederholen<input name="password_repeat" type="password" autocomplete="new-password" required minlength="12" maxlength="72"></label><div class="form-error" role="alert" hidden></div><button class="button primary" type="submit">Passwort speichern</button></form></section></div>
    </section>
  </main>
</div>

<dialog id="entry-dialog" class="modal">
  <form id="entry-form">
    <div class="modal-header"><div><p class="eyebrow">ZEIT FESTHALTEN</p><h2 id="entry-dialog-title">Zeit nachtragen</h2></div><button class="icon-button" type="button" data-close aria-label="Schließen"><svg class="icon"><use href="#i-close"/></svg></button></div>
    <div class="modal-content stack">
      <input type="hidden" name="id"><input type="hidden" name="version"><input type="hidden" name="request_key">
      <label id="entry-person-field" hidden>Person<select name="person_id" id="entry-person"><option value="">Ich</option></select></label>
      <fieldset id="entry-people-field" class="person-multi"><legend>Personen</legend><details id="entry-people" class="person-picker"><summary>Ich</summary><div class="person-options"></div></details><small>Für jede ausgewählte Person wird eine eigene Buchung mit gleicher Dauer gespeichert.</small></fieldset>
      <div class="form-row"><label>Kunde<select name="client_id" id="entry-client" required></select></label><label>Projekt / Thema <span class="optional">optional</span><select name="project_id" id="entry-project"></select></label></div>
      <label>Tätigkeit<textarea name="description" rows="2" maxlength="2000" placeholder="Was hast du gemacht?"></textarea></label>
      <label>Datum<input name="date" type="date" required min="2000-01-01" max="2100-12-31"></label>
      <fieldset class="mode-picker"><legend>Eingabeart</legend><label><input type="radio" name="mode" value="range" checked><span>Von / Bis</span></label><label><input type="radio" name="mode" value="duration"><span>Dauer</span></label><label id="timer-mode-option" hidden><input type="radio" name="mode" value="timer"><span>Stoppuhr</span></label></fieldset>
      <div id="range-fields" class="form-row"><label>Von<input name="start_time" type="time" step="60" required></label><label>Bis<input name="end_time" type="time" step="60" required></label></div>
      <label id="duration-fields" hidden>Dauer<input name="duration" inputmode="decimal" placeholder="z. B. 1:30 oder 1,5" maxlength="20"><small>Stunden:Minuten oder Dezimalstunden.</small></label>
      <div id="timer-preserved" class="info-box" hidden></div>
      <div id="entry-preview" class="entry-preview"><span>Erfasste Dauer</span><strong>–</strong></div>
      <p id="entry-batch-summary" class="batch-summary" aria-live="polite" hidden></p>
      <div class="form-error" role="alert" hidden></div>
    </div>
    <div class="modal-footer"><button id="delete-entry" class="button danger-text" type="button" hidden><svg class="icon"><use href="#i-trash"/></svg>Löschen</button><div class="modal-footer-right"><button class="button subtle" type="button" data-close>Abbrechen</button><button class="button primary" type="submit"><svg class="icon"><use href="#i-check"/></svg>Speichern</button></div></div>
  </form>
</dialog>

<dialog id="client-dialog" class="modal compact">
  <form id="client-form"><div class="modal-header"><div><p class="eyebrow">KUNDEN VERWALTEN</p><h2 id="client-dialog-title">Kunde anlegen</h2></div><button class="icon-button" type="button" data-close aria-label="Schließen"><svg class="icon"><use href="#i-close"/></svg></button></div><div class="modal-content stack"><input type="hidden" name="id"><input type="hidden" name="version"><label>Kundenname<input name="name" required maxlength="180" placeholder="Name des Kunden"></label><label>Notiz <span class="optional">optional</span><textarea name="note" rows="3" maxlength="2000" placeholder="Gut zu wissen …"></textarea></label><div class="form-error" role="alert" hidden></div></div><div class="modal-footer"><div class="modal-footer-right"><button class="button subtle" type="button" data-close>Abbrechen</button><button class="button primary" type="submit">Speichern</button></div></div></form>
</dialog>

<dialog id="project-dialog" class="modal compact">
  <form id="project-form"><div class="modal-header"><div><p class="eyebrow" id="project-client-label">PROJEKT / THEMA</p><h2 id="project-dialog-title">Projekt anlegen</h2></div><button class="icon-button" type="button" data-close aria-label="Schließen"><svg class="icon"><use href="#i-close"/></svg></button></div><div class="modal-content stack"><input type="hidden" name="id"><input type="hidden" name="version"><input type="hidden" name="client_id"><label>Projekt / Thema<input name="name" required maxlength="180" placeholder="z. B. Website oder Support"></label><div class="form-error" role="alert" hidden></div></div><div class="modal-footer"><div class="modal-footer-right"><button class="button subtle" type="button" data-close>Abbrechen</button><button class="button primary" type="submit">Speichern</button></div></div></form>
</dialog>

<dialog id="person-dialog" class="modal compact">
  <form id="person-form"><div class="modal-header"><div><p class="eyebrow">PERSONEN VERWALTEN</p><h2 id="person-dialog-title">Person anlegen</h2></div><button class="icon-button" type="button" data-close aria-label="Schließen"><svg class="icon"><use href="#i-close"/></svg></button></div><div class="modal-content stack"><input type="hidden" name="id"><input type="hidden" name="version"><label>Name<input name="name" required maxlength="180" placeholder="Vor- und Nachname"></label><label>Art<select name="kind" required><option value="colleague">Kollege / Kollegin</option><option value="partner">Partner / Partnerin</option></select></label><label>Notiz <span class="optional">optional</span><textarea name="note" rows="3" maxlength="2000" placeholder="Gut zu wissen …"></textarea></label><div class="form-error" role="alert" hidden></div></div><div class="modal-footer"><div class="modal-footer-right"><button class="button subtle" type="button" data-close>Abbrechen</button><button class="button primary" type="submit">Speichern</button></div></div></form>
</dialog>

<dialog id="confirm-dialog" class="modal compact"><form id="confirm-form"><div class="modal-header"><h2 id="confirm-title">Bitte bestätigen</h2><button class="icon-button" type="button" data-close aria-label="Schließen"><svg class="icon"><use href="#i-close"/></svg></button></div><div class="modal-content"><p id="confirm-message"></p><div class="form-error" role="alert" hidden></div></div><div class="modal-footer"><div class="modal-footer-right"><button class="button subtle" type="button" data-close>Abbrechen</button><button id="confirm-submit" class="button primary" type="submit">Bestätigen</button></div></div></form></dialog>

<div id="toast" class="toast" role="status" aria-live="polite" hidden><svg class="icon"><use href="#i-check"/></svg><span></span></div>
<noscript><div class="noscript">Bitte aktiviere JavaScript, um die Zeiterfassung zu verwenden.</div></noscript>
</body>
</html>
