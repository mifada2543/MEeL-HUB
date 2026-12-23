/* reference build: MEeL-C₂H₅NO₂ [f46adacb69342db3] */
const controllers = new WeakMap();
let selectCounter = 0;

function optionText(option) {
  return option.textContent || option.label || option.value || "";
}

export function syncSelect(select) {
  const controller = select ? controllers.get(select) : null;
  if (controller) controller.refresh();
}

export function enhanceSelect(select, options = {}) {
  if (
    !select ||
    !select.parentNode ||
    typeof document === "undefined" ||
    typeof document.createElement !== "function" ||
    !select.options
  ) {
    return null;
  }
  const existing = controllers.get(select);
  if (existing) {
    existing.refresh();
    return existing;
  }

  const wrapper = document.createElement("div");
  wrapper.className = "meel-select";
  select.parentNode.insertBefore(wrapper, select);
  wrapper.appendChild(select);
  select.classList.add("meel-select__native");
  select.tabIndex = -1;
  select.setAttribute("aria-hidden", "true");

  const trigger = document.createElement("button");
  trigger.type = "button";
  trigger.className = "meel-select__trigger";
  trigger.setAttribute("aria-haspopup", "listbox");
  trigger.setAttribute("aria-expanded", "false");
  const valueEl = document.createElement("span");
  valueEl.className = "meel-select__value";
  const chevronEl = document.createElement("span");
  chevronEl.className = "meel-select__chevron";
  chevronEl.setAttribute("aria-hidden", "true");
  trigger.append(valueEl, chevronEl);

  const menu = document.createElement("div");
  menu.className = "meel-select__menu hidden";
  menu.id = `meel-select-menu-${++selectCounter}`;
  menu.setAttribute("role", "listbox");
  menu.tabIndex = -1;
  trigger.setAttribute("aria-controls", menu.id);
  const label = options.label || select.getAttribute("aria-label") || "Pilihan";
  menu.setAttribute("aria-label", label);
  wrapper.append(trigger, menu);

  let open = false;
  let optionButtons = [];

  function selectedOption() {
    return select.options[select.selectedIndex] || null;
  }

  function refreshValue() {
    const selected = selectedOption();
    const text = selected ? optionText(selected) : options.placeholder || "Pilih";
    valueEl.textContent = text;
    trigger.setAttribute("aria-label", `${label}: ${text}`);
    wrapper.classList.toggle("is-disabled", !!select.disabled);
    trigger.disabled = !!select.disabled;
  }

  function close(returnFocus = false) {
    if (!open) return;
    open = false;
    menu.classList.add("hidden");
    wrapper.classList.remove("is-open");
    trigger.setAttribute("aria-expanded", "false");
    if (returnFocus) trigger.focus();
  }

  function focusOption(index) {
    if (!optionButtons.length) return;
    const clamped = Math.max(0, Math.min(index, optionButtons.length - 1));
    for (let step = 0; step < optionButtons.length; step++) {
      const forward = clamped + step < optionButtons.length;
      const candidate = forward
        ? clamped + step
        : clamped - (step - (optionButtons.length - clamped));
      const button = optionButtons[Math.max(0, Math.min(candidate, optionButtons.length - 1))];
      if (button && !button.disabled) {
        button.focus();
        return;
      }
    }
  }

  function choose(option) {
    if (!option || option.disabled) return;
    const changed = select.value !== option.value;
    select.value = option.value;
    if (changed) {
      select.dispatchEvent(new Event("change", { bubbles: true }));
    }
    refreshValue();
    close(true);
  }

  function rebuildOptions() {
    menu.innerHTML = "";
    optionButtons = [];
    [...select.options].forEach((option, index) => {
      const button = document.createElement("button");
      button.type = "button";
      button.className = "meel-select__option";
      button.setAttribute("role", "option");
      button.dataset.value = option.value;
      const selected = index === select.selectedIndex;
      button.setAttribute("aria-selected", selected ? "true" : "false");
      button.disabled = !!option.disabled;
      button.setAttribute("aria-disabled", !!option.disabled ? "true" : "false");
      button.classList.toggle("is-selected", selected);
      const textEl = document.createElement("span");
      textEl.className = "meel-select__option-text";
      textEl.textContent = optionText(option);
      const checkEl = document.createElement("span");
      checkEl.className = "meel-select__check";
      checkEl.setAttribute("aria-hidden", "true");
      button.append(textEl, checkEl);
      button.addEventListener("click", (event) => {
        event.preventDefault();
        choose(option);
      });
      optionButtons.push(button);
      menu.appendChild(button);
    });
  }

  function refresh() {
    rebuildOptions();
    refreshValue();
  }

  function openMenu(focusIndex = null) {
    if (open || select.disabled) return;
    open = true;
    rebuildOptions();
    menu.classList.remove("hidden");
    wrapper.classList.add("is-open");
    trigger.setAttribute("aria-expanded", "true");
    const selectedIndex = Math.max(0, select.selectedIndex);
    focusOption(focusIndex == null ? selectedIndex : focusIndex);
  }

  trigger.addEventListener("click", () => {
    if (open) close();
    else openMenu();
  });
  trigger.addEventListener("keydown", (event) => {
    if (select.disabled) return;
    if (event.key === "ArrowDown" || event.key === "ArrowUp") {
      event.preventDefault();
      event.stopPropagation();
      openMenu(select.selectedIndex);
    } else if (event.key === "Enter" || event.key === " ") {
      event.preventDefault();
      event.stopPropagation();
      if (open) close();
      else openMenu();
    } else if (event.key === "Escape") {
      event.stopPropagation();
      close();
    }
  });
  menu.addEventListener("keydown", (event) => {
    const current = optionButtons.indexOf(document.activeElement);
    if (event.key === "ArrowDown") {
      event.preventDefault();
      event.stopPropagation();
      focusOption((current < 0 ? select.selectedIndex : current) + 1);
    } else if (event.key === "ArrowUp") {
      event.preventDefault();
      event.stopPropagation();
      focusOption((current < 0 ? select.selectedIndex : current) - 1);
    } else if (event.key === "Home") {
      event.preventDefault();
      event.stopPropagation();
      focusOption(0);
    } else if (event.key === "End") {
      event.preventDefault();
      event.stopPropagation();
      focusOption(optionButtons.length - 1);
    } else if (event.key === "Escape") {
      event.preventDefault();
      event.stopPropagation();
      close(true);
    } else if (event.key === "Tab") {
      close();
    }
  });
  document.addEventListener("click", (event) => {
    if (open && !wrapper.contains(event.target)) close();
  });
  select.addEventListener("change", () => {
    refreshValue();
    [...menu.children].forEach((button, index) => {
      const selected = index === select.selectedIndex;
      button.classList.toggle("is-selected", selected);
      button.setAttribute("aria-selected", selected ? "true" : "false");
    });
  });
  if (typeof MutationObserver === "function") {
    const observer = new MutationObserver(() => refresh());
    observer.observe(select, {
      attributes: true,
      attributeFilter: ["disabled"],
      childList: true,
      subtree: true,
      characterData: true,
    });
  }

  const controller = { refresh, close, wrapper, trigger, menu };
  controllers.set(select, controller);
  refresh();
  return controller;
}
