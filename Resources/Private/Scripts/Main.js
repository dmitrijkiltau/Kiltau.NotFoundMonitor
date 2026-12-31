// a page chosen from the list becomes the target, which can still be changed
document.addEventListener("change", ({ target }) => {
	if (target.matches(".notfound-form__pages") && target.value !== "") {
		target.form.elements["moduleArguments[target]"].value = target.value;
	}
});
