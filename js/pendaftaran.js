document.addEventListener("DOMContentLoaded", function () {
    var form = document.getElementById("registerForm");
    var nama = document.getElementById("nama");
    var username = document.getElementById("username");
    var email = document.getElementById("email");
    var password = document.getElementById("password");
    var konfirmasi = document.getElementById("konfirmasi");

    if (nama) {
        nama.setAttribute("placeholder", "Nama Anda");
    }
    if (username) {
        username.setAttribute("placeholder", "username_anda");
    }
    if (email) {
        email.setAttribute("placeholder", "nama@gmail.com");
    }
    if (password) {
        password.setAttribute("placeholder", "*********");
    }
    if (konfirmasi) {
        konfirmasi.setAttribute("placeholder", "*********");
    }

    if (!form) {
        return;
    }

    form.addEventListener("submit", function (event) {
        var polaEmail = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

        if (nama.value.trim() === "") {
            alert("Nama lengkap wajib diisi.");
            nama.focus();
            event.preventDefault();
            return;
        }

        if (!/^[a-zA-Z0-9._-]{3,50}$/.test(username.value.trim())) {
            alert("Username harus 3–50 karakter dan hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung.");
            username.focus();
            event.preventDefault();
            return;
        }

        if (email.value.trim() === "") {
            alert("Email wajib diisi.");
            email.focus();
            event.preventDefault();
            return;
        }

        if (!polaEmail.test(email.value.trim())) {
            alert("Format email tidak valid.");
            email.focus();
            event.preventDefault();
            return;
        }

        if (password.value.length < 8) {
            alert("Password minimal 8 karakter.");
            password.focus();
            event.preventDefault();
            return;
        }

        if (konfirmasi.value === "") {
            alert("Konfirmasi password wajib diisi.");
            konfirmasi.focus();
            event.preventDefault();
            return;
        }

        if (password.value !== konfirmasi.value) {
            alert("Password dan konfirmasi password tidak sama.");
            konfirmasi.focus();
            event.preventDefault();
        }
    });
});