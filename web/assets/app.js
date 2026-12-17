"use strict";

(() => {
  const $ = (selector, root = document) => root.querySelector(selector);
  const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
  const state = { data: null, entries: [], page: 1, pages: 1, count: 0, offset: 0, view: "times", syncing: null, mutating: false, filterSequence: 0, editEntry: null };
  const escape = value => String(value ?? "").replace(/[&<>"']/g, char => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[char]));
  const icon = name => `<svg class="icon" aria-hidden="true"><use href="#i-${name}"/></svg>`;
  const pad = n => String(n).padStart(2, "0");
  const hours = (seconds, exact = false) => {
    seconds = Math.max(0, Math.floor(Number(seconds) || 0));
    return `${Math.floor(seconds / 3600)}:${pad(Math.floor(seconds % 3600 / 60))}${exact && seconds % 60 ? `:${pad(seconds % 60)}` : ""}`;
  };
  const berlinFormatter = options => new Intl.DateTimeFormat("de-DE", { timeZone: "Europe/Berlin", ...options });
  const dateLabel = (date, options) => berlinFormatter(options).format(new Date(`${date}T12:00:00Z`));
  const monogram = name => name.trim().split(/\s+/).slice(0, 2).map(part => [...part][0]).join("").toLocaleUpperCase("de-DE");
  let toastTimeout, filterTimeout, confirmCallback;
  let setupKey = new URLSearchParams(location.hash.slice(1)).get("setup") || "";
  if (setupKey) history.replaceState(null, "", location.pathname + location.search);

  function showError(form, message) {
    const node = $(".form-error", form);
    node.textContent = message || "";
    node.hidden = !message;
  }

  function toast(message) {
    clearTimeout(toastTimeout);
    $("#toast span").textContent = message;
    $("#toast").hidden = false;
    toastTimeout = setTimeout(() => { $("#toast").hidden = true; }, 4500);
  }

  function connection(ok) {
    $("#connection-banner").hidden = ok;
  }

  async function api(action, input, params = {}) {
    const query = new URLSearchParams({ action, ...params });
    let response;
    try {
      response = await fetch(`api.php?${query}`, {
        method: input === undefined ? "GET" : "POST",
        credentials: "same-origin",
        cache: "no-store",
        headers: input === undefined ? {} : { "Content-Type": "application/json", "X-CSRF-Token": state.data?.csrf || "" },
        body: input === undefined ? undefined : JSON.stringify(input),
        signal: AbortSignal.timeout(20000),
      });
    } catch (error) {
      connection(false);
      throw new Error("Der Server ist gerade nicht erreichbar. Bitte prüfe deine Verbindung. Prüfe vor erneutem Speichern, ob der Eintrag bereits in der Liste steht.");
    }
    let result;
    try { result = await response.json(); }
    catch { throw new Error("Der Server hat unerwartet geantwortet. Bitte versuche es erneut."); }
    connection(true);
    if (!response.ok) {
      const error = new Error(result.error || "Die Aktion konnte nicht ausgeführt werden.");
      error.status = response.status;
      if (response.status === 401 && state.data?.authenticated) {
        $$("dialog[open]").forEach(dialog => dialog.close());
        state.data.authenticated = false;
        showAuth();
      }
      throw error;
    }
    return result;
  }

  async function runForm(form, action) {
    showError(form, "");
    const buttons = $$("button", form);
    const original = buttons.map(button => button.disabled);
    buttons.forEach(button => { button.disabled = true; });
    state.mutating = true;
    try { await action(); }
    catch (error) {
      showError(form, error.message);
      if (error.status === 409) await sync().catch(() => {});
    } finally {
      buttons.forEach((button, index) => { button.disabled = original[index]; });
      state.mutating = false;
      if (form.id === "timer-form" && state.data?.authenticated) renderTimer();
    }
  }

  function formValues(form) {
    const fields = new FormData(form);
    const data = Object.fromEntries(fields);
    if ($('input[name="person_ids[]"]:not(:disabled)', form)) {
      data.person_ids = fields.getAll("person_ids[]");
      delete data["person_ids[]"];
    }
    return data;
  }

  function showAuth() {
    $("#app-view").hidden = true;
    $("#auth-view").hidden = false;
    const setup = !state.data.initialized;
    $("#setup-form").hidden = !setup;
    $("#login-form").hidden = setup;
    $("#auth-title").textContent = setup ? "Deinen Zugang einrichten." : "Willkommen zurück.";
    $("#auth-intro").textContent = setup ? "Lege einmalig deinen persönlichen Login fest." : "Melde dich an und behalte deine Zeiten im Blick.";
    if (setup && setupKey) {
      $("#setup-form").elements.setup_key.value = setupKey;
      $("#setup-key-field").hidden = true;
    }
  }

  function populateClients(select, { all = false, archived = false, value = select.value } = {}) {
    const clients = state.data.clients.filter(client => archived || !client.archived || String(client.id) === String(value));
    select.replaceChildren(new Option(all ? "Alle Kunden" : "Kunden auswählen", ""));
    clients.forEach(client => select.add(new Option(`${client.name}${client.archived ? " (archiviert)" : ""}`, String(client.id))));
    if (value && clients.some(client => String(client.id) === String(value))) select.value = String(value);
    else if (!all && clients.filter(client => !client.archived).length === 1) select.value = String(clients.find(client => !client.archived).id);
  }

  function populateProjects(select, clientId, value = select.value) {
    const projects = state.data.projects.filter(project => String(project.client_id) === String(clientId) && (!project.archived || String(project.id) === String(value)));
    select.replaceChildren(new Option("Ohne Projekt", ""));
    projects.forEach(project => select.add(new Option(`${project.name}${project.archived ? " (archiviert)" : ""}`, String(project.id))));
    select.value = projects.some(project => String(project.id) === String(value)) ? String(value) : "";
  }

  function populatePeople(select, { all = false, archived = false, value = select.value } = {}) {
    const people = state.data.people.filter(person => archived || !person.archived || String(person.id) === String(value));
    select.replaceChildren(new Option(all ? "Alle Personen" : "Ich", ""));
    if (all) select.add(new Option("Nur meine Zeiten", "self"));
    people.forEach(person => select.add(new Option(`${person.name}${person.archived ? " (archiviert)" : ""}`, String(person.id))));
    select.value = value === "self" && all || people.some(person => String(person.id) === String(value)) ? String(value) : "";
  }

  function pickerSelection(picker) {
    return $$('input[name="person_ids[]"]:checked', picker).map(input => input.value);
  }

  function pickerSummary(picker) {
    const selected = $$('input[name="person_ids[]"]:checked', picker);
    const names = selected.map(input => input.dataset.name);
    const summary = $("summary", picker);
    summary.textContent = names.length > 2 ? `${names[0]} + ${names.length - 1}` : names.join(", ") || "Personen auswählen";
    summary.title = names.join(", ");
    summary.setAttribute("aria-label", `Personen auswählen: ${names.join(", ") || "keine ausgewählt"}`);
  }

  function populatePicker(picker, selected = ["self"], disabled = false) {
    const choices = [{ id: "self", name: "Ich" }, ...state.data.people.filter(person => !person.archived || selected.includes(String(person.id))).map(person => ({ id: String(person.id), name: person.name }))];
    $(".person-options", picker).innerHTML = choices.map(person => `<label><input type="checkbox" name="person_ids[]" value="${escape(person.id)}" data-name="${escape(person.name)}"${selected.includes(person.id) ? " checked" : ""}${disabled ? " disabled" : ""}><span>${escape(person.name)}</span></label>`).join("");
    picker.dataset.initialized = "true";
    pickerSummary(picker);
  }

  function renderApp() {
    $("#auth-view").hidden = true;
    $("#app-view").hidden = false;
    const data = state.data;
    $("#user-name").textContent = data.user.display_name;
    $("#user-initial").textContent = monogram(data.user.display_name);
    $("#account-name").textContent = data.user.display_name;
    $("#account-username").textContent = data.user.username;
    $("#today-label").textContent = dateLabel(data.today, { weekday: "long", day: "numeric", month: "long", year: "numeric" }).toLocaleUpperCase("de-DE");
    $("#stat-month-label").textContent = dateLabel(data.today, { month: "long", year: "numeric" });
    ["today", "week", "month"].forEach(period => {
      const node = $(`#stat-${period}`);
      node.innerHTML = `${hours(data.summary[period])} <small>Std.</small>`;
      node.title = `${hours(data.summary[period], true)} Stunden · alle Personen (ohne laufende Stoppuhr)`;
    });
    populateClients($("#filter-client"), { all: true, archived: true });
    populatePeople($("#filter-person"), { all: true, archived: true });
    renderTimer();
    renderClients();
    renderPeople();
  }

  function renderTimer() {
    const timer = state.data.timer;
    const form = $("#timer-form");
    const activeClients = state.data.clients.filter(client => !client.archived);
    $(".timer-card").classList.toggle("running", !!timer);
    $("#timer-dot").classList.toggle("idle", !timer);
    $("#timer-status").textContent = timer ? "LÄUFT" : "BEREIT";
    $("#timer-hint").textContent = timer
      ? `Seit ${berlinFormatter({ hour: "2-digit", minute: "2-digit" }).format(new Date(timer.started_at * 1000))} Uhr · ${timer.person_names.join(", ")} · ${timer.client_name}`
      : "Personen und Kunde auswählen und gemeinsam loslegen.";
    const client = $("#timer-client"), project = $("#timer-project");
    const wasRunning = form.dataset.running === "true";
    populateClients(client, { value: timer ? String(timer.client_id) : client.value });
    populateProjects(project, client.value, timer ? String(timer.project_id || "") : project.value);
    const picker = $("#timer-people");
    const selected = timer ? timer.person_ids : picker.dataset.initialized ? pickerSelection(picker) : ["self"];
    populatePicker(picker, selected, !!timer || !activeClients.length);
    if (timer) $("#timer-description").value = timer.description;
    else if (wasRunning) $("#timer-description").value = "";
    form.dataset.running = String(!!timer);
    $$("input,select", form).forEach(input => { input.disabled = !!timer || !activeClients.length; });
    $("#timer-action").disabled = !timer && !activeClients.length;
    $("#timer-action").innerHTML = timer ? `${icon("stop")}<span>Stoppen & speichern</span>` : `${icon("play")}<span>Starten</span>`;
    $("#timer-onboarding").hidden = activeClients.length > 0 || !!timer;
    updateClock();
  }

  function updateClock() {
    if (!state.data?.authenticated) return;
    const timer = state.data.timer;
    const seconds = timer ? Math.max(0, Math.floor((Date.now() + state.offset) / 1000) - timer.started_at) : 0;
    $("#timer-clock").innerHTML = `${pad(Math.floor(seconds / 3600))}:${pad(Math.floor(seconds % 3600 / 60))}<span>:${pad(seconds % 60)}</span>`;
  }

  async function sync() {
    if (state.syncing) return state.syncing;
    state.syncing = (async () => {
      const data = await api("bootstrap");
      state.offset = data.server_now * 1000 - Date.now();
      state.data = data;
      if (!data.authenticated) { showAuth(); return; }
      if (!$("#filter-from").value) setPeriod("month");
      renderApp();
      await loadEntries();
    })();
    try { await state.syncing; }
    finally { state.syncing = null; $("#loading").hidden = true; }
  }

  function view(name) {
    state.view = name;
    ["times", "clients", "people", "settings"].forEach(item => { $(`#${item}-view`).hidden = name !== item; });
    $$("[data-view]").forEach(button => {
      button.classList.toggle("active", button.dataset.view === name);
      if (button.dataset.view === name) button.setAttribute("aria-current", "page");
      else button.removeAttribute("aria-current");
    });
    document.title = `LAUN IT · ${name === "times" ? "Zeit" : name === "clients" ? "Kunden & Projekte" : name === "people" ? "Personen" : "Einstellungen"}`;
    window.scrollTo(0, 0);
  }

  function setPeriod(period) {
    const today = state.data.today;
    const base = new Date(`${today}T12:00:00Z`);
    let from = new Date(base), to = new Date(base);
    if (period === "month" || period === "last-month") {
      const offset = period === "last-month" ? -1 : 0;
      from = new Date(Date.UTC(base.getUTCFullYear(), base.getUTCMonth() + offset, 1, 12));
      to = new Date(Date.UTC(base.getUTCFullYear(), base.getUTCMonth() + offset + 1, 0, 12));
    } else if (period === "week") {
      const day = (base.getUTCDay() + 6) % 7;
      from.setUTCDate(base.getUTCDate() - day);
      to.setUTCDate(base.getUTCDate() - day + 6);
    } else if (period === "custom") return;
    $("#filter-from").value = from.toISOString().slice(0, 10);
    $("#filter-to").value = to.toISOString().slice(0, 10);
    $("#period").value = period;
  }

  function filterValues() {
    return { from: $("#filter-from").value, to: $("#filter-to").value, client_id: $("#filter-client").value, person_id: $("#filter-person").value, search: $("#filter-search").value.trim(), page: String(state.page) };
  }

  async function loadEntries() {
    const sequence = ++state.filterSequence;
    const errorNode = $("#list-error");
    errorNode.hidden = true;
    if (!$("#filter-form").reportValidity()) return;
    try {
      const result = await api("entries", undefined, filterValues());
      if (sequence !== state.filterSequence) return;
      state.entries = result.entries;
      state.pages = result.pages;
      state.count = result.count;
      if (state.page > result.pages) { state.page = result.pages; return loadEntries(); }
      renderEntries(result);
    } catch (error) {
      if (sequence !== state.filterSequence) return;
      errorNode.textContent = error.message;
      errorNode.hidden = false;
    }
  }

  function renderEntries(result) {
    $("#entry-count").textContent = String(result.count);
    $("#entries-body").innerHTML = result.entries.map(entry => {
      const day = dateLabel(entry.work_date, { day: "2-digit", month: "2-digit", year: "numeric" });
      const weekday = dateLabel(entry.work_date, { weekday: "short" });
      const period = entry.start_time ? `${entry.start_time} – ${entry.end_time}` : "Dauer erfasst";
      return `<tr><td class="date-cell"><strong>${escape(day)}</strong><small>${escape(weekday)}</small></td>
        <td><div class="client-cell"><span class="client-monogram palette-${Number(entry.client_id) % 5}">${escape(monogram(entry.client_name))}</span><div><strong>${escape(entry.client_name)}</strong><small>${escape(entry.project_name || "Ohne Projekt")}</small><small class="entry-person">${icon("users")}${escape(entry.person_name || "Ich")}</small></div></div></td>
        <td class="description-cell">${escape(entry.description || "–")}</td>
        <td class="period-cell">${escape(period)}${entry.mode === "timer" ? `<br><span class="source-badge">${icon("clock")}Stoppuhr</span>` : ""}</td>
        <td class="duration-cell align-right">${hours(entry.duration_seconds, true)} <small>h</small></td>
        <td><button class="icon-button" data-edit-entry="${Number(entry.id)}" aria-label="Zeit vom ${escape(day)} bearbeiten" title="Bearbeiten">${icon("edit")}</button></td></tr>`;
    }).join("");
    const empty = $("#entries-empty");
    empty.hidden = result.entries.length > 0;
    const filters = filterValues();
    const hasFilter = !!filters.client_id || !!filters.person_id || !!filters.search || $("#period").value !== "month";
    $("h3", empty).textContent = hasFilter ? "Keine Zeiten im gewählten Zeitraum" : "Noch keine Zeiten erfasst";
    $("p", empty).textContent = hasFilter ? "Passe den Zeitraum oder deine Filter an." : "Starte die Stoppuhr oder trage deine erste Zeit nach.";
    $("#empty-add").hidden = hasFilter;
    $("#list-caption").textContent = `${result.count} ${result.count === 1 ? "Eintrag" : "Einträge"}`;
    $("#list-total").innerHTML = `${hours(result.total_seconds, true)} <small>Std.</small>`;
    $("#pagination").hidden = result.pages <= 1;
    $("#page-label").textContent = `${state.page} / ${result.pages}`;
    $("#previous-page").disabled = state.page <= 1;
    $("#next-page").disabled = state.page >= result.pages;
    $("#export-csv").disabled = result.count === 0;
  }

  function renderClients() {
    const showArchived = $("#show-archived").checked;
    const clients = state.data.clients.filter(client => showArchived || !client.archived);
    const activeCount = state.data.clients.filter(client => !client.archived).length;
    $("#client-count").textContent = `${activeCount} ${activeCount === 1 ? "aktiver Kunde" : "aktive Kunden"}`;
    $("#clients-empty").hidden = clients.length > 0;
    $("#clients-grid").innerHTML = clients.map(client => {
      const projects = state.data.projects.filter(project => project.client_id === client.id && (showArchived || !project.archived));
      const activeProjects = projects.filter(project => !project.archived).length;
      return `<article class="client-card panel${client.archived ? " archived" : ""}"><div class="client-card-header"><span class="client-monogram palette-${Number(client.id) % 5}">${escape(monogram(client.name))}</span><div class="client-card-name"><h2>${escape(client.name)}${client.archived ? '<span class="archive-tag">Archiviert</span>' : ""}</h2><small>${activeProjects} ${activeProjects === 1 ? "Projekt / Thema" : "Projekte / Themen"}</small></div><div class="client-actions"><button class="icon-button" data-action="edit-client" data-id="${Number(client.id)}" aria-label="${escape(client.name)} bearbeiten" title="Kunde bearbeiten">${icon("edit")}</button><button class="icon-button" data-action="archive-client" data-id="${Number(client.id)}" aria-label="${client.archived ? "Kunde wiederherstellen" : "Kunde archivieren"}" title="${client.archived ? "Wiederherstellen" : "Archivieren"}">${icon(client.archived ? "refresh" : "archive")}</button></div></div>
        ${client.note ? `<p class="client-note">${escape(client.note)}</p>` : ""}
        <div class="project-list">${projects.length ? projects.map(project => `<div class="project-row${project.archived ? " archived" : ""}">${icon("folder")}<span>${escape(project.name)}${project.archived ? '<small class="archive-tag">Archiviert</small>' : ""}</span>${!client.archived ? `<button class="icon-button" data-action="edit-project" data-id="${Number(project.id)}" aria-label="${escape(project.name)} bearbeiten" title="Projekt bearbeiten">${icon("edit")}</button><button class="icon-button" data-action="archive-project" data-id="${Number(project.id)}" aria-label="${project.archived ? "Projekt wiederherstellen" : "Projekt archivieren"}" title="${project.archived ? "Wiederherstellen" : "Archivieren"}">${icon(project.archived ? "refresh" : "archive")}</button>` : ""}</div>`).join("") : '<p class="project-empty">Noch keine Projekte angelegt.</p>'}</div>
        <div class="client-card-footer">${!client.archived ? `<button class="text-button" data-action="add-project" data-id="${Number(client.id)}">${icon("plus")}Projekt / Thema anlegen</button>` : '<span class="muted">Vorhandene Zeiten bleiben erhalten.</span>'}</div></article>`;
    }).join("");
  }

  function openClient(client = null, afterSave = null) {
    const form = $("#client-form");
    form.reset();
    showError(form, "");
    form.elements.id.value = client?.id || "";
    form.elements.version.value = client?.version || "";
    form.elements.name.value = client?.name || "";
    form.elements.note.value = client?.note || "";
    form.afterSave = afterSave;
    $("#client-dialog-title").textContent = client ? "Kunde bearbeiten" : "Kunde anlegen";
    $("#client-dialog").showModal();
  }

  function renderPeople() {
    const showArchived = $("#show-archived-people").checked;
    const people = state.data.people.filter(person => showArchived || !person.archived);
    const activeCount = state.data.people.filter(person => !person.archived).length;
    $("#person-count").textContent = `${activeCount} ${activeCount === 1 ? "aktive Person" : "aktive Personen"}`;
    $("#people-empty").hidden = people.length > 0;
    $("#people-grid").innerHTML = people.map(person => `<article class="client-card person-card panel${person.archived ? " archived" : ""}"><div class="client-card-header"><span class="client-monogram palette-${Number(person.id) % 5}">${escape(monogram(person.name))}</span><div class="client-card-name"><h2>${escape(person.name)}${person.archived ? '<span class="archive-tag">Archiviert</span>' : ""}</h2><small>${person.kind === "colleague" ? "Kollege / Kollegin" : "Partner / Partnerin"}</small></div><div class="client-actions"><button class="icon-button" data-person-action="edit" data-id="${Number(person.id)}" aria-label="${escape(person.name)} bearbeiten" title="Bearbeiten">${icon("edit")}</button><button class="icon-button" data-person-action="archive" data-id="${Number(person.id)}" aria-label="${person.archived ? "Person wiederherstellen" : "Person archivieren"}" title="${person.archived ? "Wiederherstellen" : "Archivieren"}">${icon(person.archived ? "refresh" : "archive")}</button></div></div>${person.note ? `<p class="client-note">${escape(person.note)}</p>` : ""}</article>`).join("");
  }

  function openPerson(person = null) {
    const form = $("#person-form");
    form.reset();
    showError(form, "");
    form.elements.id.value = person?.id || "";
    form.elements.version.value = person?.version || "";
    form.elements.name.value = person?.name || "";
    form.elements.kind.value = person?.kind || "colleague";
    form.elements.note.value = person?.note || "";
    $("#person-dialog-title").textContent = person ? "Person bearbeiten" : "Person anlegen";
    $("#person-dialog").showModal();
  }

  function openProject(clientId, project = null) {
    const form = $("#project-form");
    form.reset();
    showError(form, "");
    form.elements.id.value = project?.id || "";
    form.elements.version.value = project?.version || "";
    form.elements.client_id.value = clientId;
    form.elements.name.value = project?.name || "";
    $("#project-client-label").textContent = state.data.clients.find(client => client.id === Number(clientId))?.name || "PROJEKT / THEMA";
    $("#project-dialog-title").textContent = project ? "Projekt bearbeiten" : "Projekt anlegen";
    $("#project-dialog").showModal();
  }

  function openEntry(entry = null) {
    if (!state.data.clients.some(client => !client.archived) && !entry) {
      openClient(null, () => openEntry());
      return;
    }
    state.editEntry = entry;
    const form = $("#entry-form");
    form.reset();
    showError(form, "");
    form.elements.id.value = entry?.id || "";
    form.elements.version.value = entry?.version || "";
    form.elements.request_key.value = crypto.randomUUID();
    populateClients($("#entry-client"), { value: entry ? String(entry.client_id) : $("#timer-client").value });
    populateProjects($("#entry-project"), $("#entry-client").value, String(entry?.project_id || ""));
    populatePeople($("#entry-person"), { value: entry ? String(entry.person_id || "") : "" });
    $("#entry-person-field").hidden = !entry;
    $("#entry-person").disabled = !entry;
    $("#entry-people-field").hidden = !!entry;
    populatePicker($("#entry-people"), entry ? [entry.person_id === null ? "self" : String(entry.person_id)] : pickerSelection($("#timer-people")), !!entry);
    $("#entry-people").open = false;
    form.elements.description.value = entry?.description || "";
    form.elements.date.value = entry?.work_date || state.data.today;
    form.elements.start_time.value = entry?.start_time || "";
    form.elements.end_time.value = entry?.end_time || "";
    form.elements.duration.value = entry ? hours(entry.duration_seconds) : "";
    form.elements.mode.value = entry?.mode || "range";
    $("#timer-mode-option").hidden = entry?.mode !== "timer";
    $("#entry-dialog-title").textContent = entry ? "Zeit bearbeiten" : "Zeit nachtragen";
    $("#delete-entry").hidden = !entry;
    updateEntryMode();
    $("#entry-dialog").showModal();
  }

  // Convert a wall time in Berlin without relying on the device's timezone.
  function berlinEpoch(date, time) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(date) || !/^\d{2}:\d{2}$/.test(time)) return null;
    const target = Date.parse(`${date}T${time}:00Z`);
    let candidate = target;
    const formatter = new Intl.DateTimeFormat("en-CA", { timeZone: "Europe/Berlin", year: "numeric", month: "2-digit", day: "2-digit", hour: "2-digit", minute: "2-digit", second: "2-digit", hourCycle: "h23" });
    for (let count = 0; count < 3; count++) {
      const parts = Object.fromEntries(formatter.formatToParts(new Date(candidate)).map(part => [part.type, part.value]));
      const represented = Date.parse(`${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}:${parts.second}Z`);
      if (represented === target) return candidate;
      candidate += target - represented;
    }
    return null;
  }

  function updateEntryMode() {
    const form = $("#entry-form"), mode = form.elements.mode.value;
    $("#range-fields").hidden = mode !== "range";
    $("#duration-fields").hidden = mode !== "duration";
    $("#timer-preserved").hidden = mode !== "timer";
    form.elements.start_time.required = mode === "range";
    form.elements.end_time.required = mode === "range";
    form.elements.duration.required = mode === "duration";
    form.elements.start_time.disabled = mode !== "range";
    form.elements.end_time.disabled = mode !== "range";
    form.elements.duration.disabled = mode !== "duration";
    form.elements.date.readOnly = mode === "timer";
    let seconds = null;
    if (mode === "timer" && state.editEntry) {
      seconds = state.editEntry.duration_seconds;
      $("#timer-preserved").textContent = `Originalzeit der Stoppuhr: ${hours(seconds, true)} Stunden. Zum Korrigieren von Zeit oder Datum wähle „Von / Bis“ oder „Dauer“.`;
    } else if (mode === "duration") {
      const value = form.elements.duration.value.trim();
      const match = /^(\d{1,2}):([0-5]\d)$/.exec(value);
      if (match) seconds = (Number(match[1]) * 60 + Number(match[2])) * 60;
      else if (/^\d{1,2}(?:[.,]\d{1,4})?$/.test(value)) seconds = Math.round(Number(value.replace(",", ".")) * 3600);
    } else if (mode === "range") {
      const start = berlinEpoch(form.elements.date.value, form.elements.start_time.value);
      const end = berlinEpoch(form.elements.date.value, form.elements.end_time.value);
      if (start !== null && end !== null) seconds = (end - start) / 1000;
    }
    const valid = seconds > 0 && seconds <= 90000;
    const count = state.editEntry ? 1 : pickerSelection($("#entry-people")).length;
    $("#entry-preview span").textContent = state.editEntry ? "Erfasste Dauer" : "Dauer pro Person";
    $("#entry-preview strong").textContent = valid ? `${hours(seconds, true)} Std.` : "–";
    $("#entry-batch-summary").hidden = !!state.editEntry;
    $("#entry-batch-summary").textContent = count === 0 ? "Bitte wähle mindestens eine Person aus." : `${count} ${count === 1 ? "Person" : "Personen"} · ${valid ? hours(seconds * count, true) : "–"} Std. insgesamt`;
  }

  function confirmAction(title, message, label, action, danger = false) {
    $("#confirm-title").textContent = title;
    $("#confirm-message").textContent = message;
    $("#confirm-submit").textContent = label;
    $("#confirm-submit").className = `button ${danger ? "danger" : "primary"}`;
    showError($("#confirm-form"), "");
    confirmCallback = action;
    $("#confirm-dialog").showModal();
  }

  $("#login-form").addEventListener("submit", event => {
    event.preventDefault();
    const form = event.currentTarget;
    runForm(form, async () => { await api("login", formValues(form)); form.reset(); await sync(); toast("Angemeldet. Schön, dass du da bist."); });
  });

  $("#setup-form").addEventListener("submit", event => {
    event.preventDefault();
    const form = event.currentTarget;
    runForm(form, async () => {
      const data = formValues(form);
      if (data.password !== data.password_repeat) throw new Error("Die Passwörter stimmen nicht überein.");
      await api("setup", data);
      form.reset(); setupKey = "";
      await sync();
      toast("Dein Zugang ist eingerichtet. Lege jetzt deinen ersten Kunden an.");
    });
  });

  ["logout", "logout-settings"].forEach(id => $(`#${id}`).addEventListener("click", async event => {
    const button = event.currentTarget; button.disabled = true;
    try { await api("logout", {}); await sync(); }
    catch (error) { toast(error.message); }
    finally { button.disabled = false; }
  }));

  $$("[data-view]").forEach(button => button.addEventListener("click", () => view(button.dataset.view)));
  $$("[data-close]").forEach(button => button.addEventListener("click", () => button.closest("dialog").close()));
  $("#new-entry").addEventListener("click", () => openEntry());
  $("#empty-add").addEventListener("click", () => openEntry());
  ["new-client", "timer-add-client", "client-empty-add"].forEach(id => $(`#${id}`).addEventListener("click", () => openClient()));
  $("#show-archived").addEventListener("change", renderClients);
  $("#show-archived-people").addEventListener("change", renderPeople);
  ["new-person", "person-empty-add"].forEach(id => $(`#${id}`).addEventListener("click", () => openPerson()));

  $("#timer-client").addEventListener("change", () => populateProjects($("#timer-project"), $("#timer-client").value, ""));
  ["timer-people", "entry-people"].forEach(id => $(`#${id}`).addEventListener("change", () => {
    pickerSummary($(`#${id}`));
    if (id === "entry-people") updateEntryMode();
  }));
  document.addEventListener("click", event => {
    $$(".person-picker[open]").forEach(picker => { if (!picker.contains(event.target)) picker.open = false; });
  });
  document.addEventListener("keydown", event => {
    const open = $$(".person-picker[open]");
    if (event.key === "Escape" && open.length) {
      event.preventDefault();
      open.forEach(picker => { picker.open = false; });
    }
  });
  $("#timer-form").addEventListener("submit", event => {
    event.preventDefault();
    const form = event.currentTarget;
    runForm(form, async () => {
      const timer = state.data.timer;
      if (!timer && !pickerSelection($("#timer-people")).length) throw new Error("Bitte wähle mindestens eine Person aus.");
      const result = timer ? await api("timer_stop", { token: timer.token }) : await api("timer_start", formValues(form));
      $("#timer-people").open = false;
      await sync();
      toast(timer ? `${result.saved_people > 1 ? `Zeiten für ${result.saved_people} Personen gespeichert.` : "Zeit gespeichert."}${result.saved_days > 1 ? " Auf die Kalendertage verteilt." : ""}` : "Die Stoppuhr läuft.");
    });
  });

  $("#entry-client").addEventListener("change", () => populateProjects($("#entry-project"), $("#entry-client").value, ""));
  $("#entry-form").addEventListener("input", updateEntryMode);
  $("#entry-form").addEventListener("change", updateEntryMode);
  $("#entry-form").addEventListener("submit", event => {
    event.preventDefault();
    const form = event.currentTarget;
    runForm(form, async () => {
      const data = formValues(form);
      if (!state.editEntry && !data.person_ids.length) throw new Error("Bitte wähle mindestens eine Person aus.");
      const result = await api("entry_save", data);
      $("#entry-dialog").close();
      if (data.date < $("#filter-from").value || data.date > $("#filter-to").value) {
        $("#period").value = "custom";
        $("#filter-from").value = data.date;
        $("#filter-to").value = data.date;
      }
      $("#filter-client").value = "";
      $("#filter-person").value = "";
      $("#filter-search").value = "";
      state.page = 1;
      await sync();
      toast(result.saved_entries > 1 ? `${result.saved_entries} Zeitbuchungen gespeichert.` : "Zeit gespeichert.");
    });
  });

  $("#entries-body").addEventListener("click", event => {
    const button = event.target.closest("[data-edit-entry]");
    if (!button) return;
    const entry = state.entries.find(item => item.id === Number(button.dataset.editEntry));
    if (entry) openEntry(entry);
  });

  $("#delete-entry").addEventListener("click", () => {
    const entry = state.editEntry;
    if (!entry) return;
    confirmAction("Zeit löschen?", `Die Buchung für ${entry.client_name} vom ${dateLabel(entry.work_date, { day: "2-digit", month: "2-digit", year: "numeric" })} wird dauerhaft gelöscht.`, "Zeit löschen", async () => {
      await api("entry_delete", { id: entry.id, version: entry.version });
      $("#entry-dialog").close();
      await sync();
      toast("Zeit gelöscht.");
    }, true);
  });

  $("#client-form").addEventListener("submit", event => {
    event.preventDefault();
    const form = event.currentTarget;
    runForm(form, async () => {
      await api("client_save", formValues(form));
      $("#client-dialog").close();
      await sync();
      toast("Kunde gespeichert.");
      form.afterSave?.();
      form.afterSave = null;
    });
  });

  $("#project-form").addEventListener("submit", event => {
    event.preventDefault();
    const form = event.currentTarget;
    runForm(form, async () => {
      await api("project_save", formValues(form));
      $("#project-dialog").close();
      await sync();
      toast("Projekt gespeichert.");
    });
  });

  $("#person-form").addEventListener("submit", event => {
    event.preventDefault();
    const form = event.currentTarget;
    runForm(form, async () => {
      await api("person_save", formValues(form));
      $("#person-dialog").close();
      await sync();
      toast("Person gespeichert.");
    });
  });

  $("#people-grid").addEventListener("click", event => {
    const button = event.target.closest("[data-person-action]");
    if (!button) return;
    const person = state.data.people.find(item => item.id === Number(button.dataset.id));
    if (!person) return;
    if (button.dataset.personAction === "edit") { openPerson(person); return; }
    confirmAction(`Person ${person.archived ? "wiederherstellen" : "archivieren"}?`, person.archived ? `„${person.name}“ steht danach wieder für neue Zeitbuchungen zur Verfügung.` : `„${person.name}“ wird für neue Buchungen ausgeblendet. Alle bisherigen Zeiten bleiben erhalten.`, person.archived ? "Wiederherstellen" : "Archivieren", async () => {
      await api("person_archive", { id: person.id, version: person.version, archived: !person.archived });
      await sync();
      toast(person.archived ? "Person wiederhergestellt." : "Person archiviert.");
    });
  });

  $("#clients-grid").addEventListener("click", event => {
    const button = event.target.closest("[data-action]");
    if (!button) return;
    const id = Number(button.dataset.id), action = button.dataset.action;
    const client = state.data.clients.find(item => item.id === id);
    const project = state.data.projects.find(item => item.id === id);
    if (action === "edit-client" && client) openClient(client);
    if (action === "add-project" && client) openProject(id);
    if (action === "edit-project" && project) openProject(project.client_id, project);
    if (action === "archive-client" || action === "archive-project") {
      const isClient = action === "archive-client";
      const item = isClient ? client : project;
      if (!item) return;
      const type = isClient ? "Kunde" : "Projekt";
      confirmAction(`${type} ${item.archived ? "wiederherstellen" : "archivieren"}?`, item.archived ? `„${item.name}“ steht danach wieder für neue Zeiteinträge zur Verfügung.` : `„${item.name}“ wird für neue Buchungen ausgeblendet. Alle bisherigen Zeiten bleiben erhalten.`, item.archived ? "Wiederherstellen" : "Archivieren", async () => {
        await api(isClient ? "client_archive" : "project_archive", { id, version: item.version, archived: !item.archived });
        await sync();
        toast(item.archived ? `${type} wiederhergestellt.` : `${type} archiviert.`);
      });
    }
  });

  $("#confirm-form").addEventListener("submit", event => {
    event.preventDefault();
    runForm(event.currentTarget, async () => { await confirmCallback(); $("#confirm-dialog").close(); });
  });

  $("#password-form").addEventListener("submit", event => {
    event.preventDefault();
    const form = event.currentTarget;
    runForm(form, async () => {
      const data = formValues(form);
      if (data.new_password !== data.password_repeat) throw new Error("Die neuen Passwörter stimmen nicht überein.");
      await api("password", data);
      form.reset();
      await sync();
      toast("Passwort geändert.");
    });
  });

  function filtersChanged() { state.page = 1; loadEntries(); }
  $("#period").addEventListener("change", () => { setPeriod($("#period").value); filtersChanged(); });
  ["filter-from", "filter-to"].forEach(id => $(`#${id}`).addEventListener("change", () => { $("#period").value = "custom"; filtersChanged(); }));
  $("#filter-client").addEventListener("change", filtersChanged);
  $("#filter-person").addEventListener("change", filtersChanged);
  $("#filter-search").addEventListener("input", () => { clearTimeout(filterTimeout); filterTimeout = setTimeout(filtersChanged, 300); });
  $("#filter-form").addEventListener("submit", event => { event.preventDefault(); filtersChanged(); });
  $("#previous-page").addEventListener("click", () => { if (state.page > 1) { state.page--; loadEntries(); } });
  $("#next-page").addEventListener("click", () => { if (state.page < state.pages) { state.page++; loadEntries(); } });

  $("#export-csv").addEventListener("click", async () => {
    const button = $("#export-csv"); button.disabled = true;
    try {
      const response = await fetch(`api.php?${new URLSearchParams({ action: "export", ...filterValues() })}`, { credentials: "same-origin", cache: "no-store", signal: AbortSignal.timeout(30000) });
      if (!response.ok) { const result = await response.json(); throw new Error(result.error || "Export fehlgeschlagen."); }
      const url = URL.createObjectURL(await response.blob());
      const anchor = document.createElement("a");
      anchor.href = url;
      anchor.download = `LAUN-IT-Zeiten-${$("#filter-from").value}-${$("#filter-to").value}.csv`;
      document.body.append(anchor); anchor.click(); anchor.remove();
      setTimeout(() => URL.revokeObjectURL(url), 10000);
      toast("CSV exportiert.");
    } catch (error) { toast(error.message || "Der Export ist gerade nicht möglich."); }
    finally { button.disabled = !state.count; }
  });

  $("#reconnect").addEventListener("click", () => sync().catch(error => toast(error.message)));
  window.addEventListener("online", () => sync().catch(() => {}));
  window.addEventListener("offline", () => connection(false));
  document.addEventListener("visibilitychange", () => { if (document.visibilityState === "visible" && state.data?.authenticated && !state.mutating) sync().catch(() => {}); });
  setInterval(updateClock, 1000);
  setInterval(() => { if (document.visibilityState === "visible" && state.data?.authenticated && !state.mutating) sync().catch(() => {}); }, 15000);
  sync().catch(error => {
    $("#auth-view").hidden = false;
    $("#auth-title").textContent = "Verbindung nicht möglich.";
    $("#auth-intro").textContent = error.message;
    $("#loading").hidden = true;
    const retry = document.createElement("button");
    retry.className = "button primary full"; retry.textContent = "Erneut versuchen";
    retry.addEventListener("click", () => location.reload());
    $(".auth-box").append(retry);
  });
})();
