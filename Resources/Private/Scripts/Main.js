// The Neos backend sets no viewport, so phones would show the module as a shrunken desktop page.
if (!document.querySelector('meta[name="viewport"]')) {
	const viewport = document.createElement("meta");
	viewport.name = "viewport";
	viewport.content = "width=device-width, initial-scale=1";
	document.head.append(viewport);
}

// htmx loads the form on the first click, every click shows or hides it.
document.addEventListener("click", ({ target }) => {
	const toggle = target.closest("button.notfound-toggle");
	const row = toggle && document.getElementById(toggle.getAttribute("aria-controls"));
	if (!row) {
		return;
	}
	row.hidden = !row.hidden;
	toggle.setAttribute("aria-expanded", String(!row.hidden));
});

// on narrow screens the sidebar is only shown on request
document.addEventListener("click", ({ target }) => {
	const toggle = target.closest(".notfound-sidebar-toggle");
	const sidebar = toggle && document.getElementById(toggle.getAttribute("aria-controls"));
	if (!sidebar) {
		return;
	}
	toggle.setAttribute("aria-expanded", String(sidebar.classList.toggle("notfound-sidebar--open")));
});

// what the last change came to says nothing about another part of the list
document.addEventListener("htmx:beforeRequest", ({ detail }) => {
	if (detail.elt.closest(".notfound-filter, .notfound-pager")) {
		document.getElementById("notfound-message")?.replaceChildren();
	}
});

// a page chosen from the list becomes the target, which can still be changed
document.addEventListener("change", ({ target }) => {
	if (target.matches(".notfound-form__pages") && target.value !== "") {
		target.form.elements["moduleArguments[target]"].value = target.value;
	}
});

// Once the session has expired, a background request is redirected to the login page, which htmx would paste into the
// module without its styles. Loading the whole page again shows the login page as it should look.
document.addEventListener("htmx:beforeSwap", (event) => {
	if (/\/neos\/login(\?|$)/.test(event.detail.xhr.responseURL)) {
		event.detail.shouldSwap = false;
		window.location.reload();
	}
});
