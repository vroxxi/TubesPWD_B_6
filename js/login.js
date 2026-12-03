document.addEventListener("DOMContentLoaded", function () {
    var form = document.getElementById("loginForm");
    var identifier = document.getElementById("identifier");
    var password = document.getElementById("password");

    if (identifier) {
        identifier.setAttribute("placeholder", "username atau nama@email.com");
    }
    if (password) {
        password.setAttribute("placeholder", "********");
    }

    if (!form) {
        return;
    }

    form.addEventListener("submit", function (event) {
        if (identifier.value.trim() === "") {
            alert("Username atau email wajib diisi.");
            identifier.focus();
            event.preventDefault();
            return;
        }

        if (password.value.trim() === "") {
            alert("Password wajib diisi.");
            password.focus();
            event.preventDefault();
        }
    });
});