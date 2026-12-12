document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('formUtenteDipendente');
    const list = document.getElementById('listaUtentiDipendenti');
    const alertBox = document.getElementById('utentiAlert');
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';

    if (!form || !list || !alertBox) return;

    async function caricaUtenti() {
        const response = await fetch('php/auth/employees.php');
        const result = await response.json();
        if (!response.ok || !result.success) {
            throw new Error(result.error || 'Impossibile caricare le utenze.');
        }

        list.replaceChildren();
        if (result.data.length === 0) {
            list.innerHTML = '<div class="list-group-item text-muted">Nessun dipendente registrato.</div>';
            return;
        }

        result.data.forEach(user => {
            const item = document.createElement('div');
            item.className = 'list-group-item d-flex justify-content-between align-items-center';
            const name = document.createElement('span');
            name.className = 'fw-semibold';
            name.textContent = user.nome;
            const email = document.createElement('span');
            email.className = 'text-muted small';
            email.textContent = user.email;
            item.append(name, email);
            list.appendChild(item);
        });
    }

    document.getElementById('utentiModal')?.addEventListener('show.bs.modal', () => {
        caricaUtenti().catch(error => {
            list.textContent = error.message;
        });
    });

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (!window.impostaStatoInvioForm(form, true)) return;
        alertBox.textContent = '';
        try {
            const response = await fetch('php/auth/employees.php', {
                method: 'POST',
                headers: { 'X-CSRF-Token': csrfToken },
                body: new FormData(form),
            });
            const result = await response.json();
            if (!response.ok || !result.success) {
                throw new Error(result.error || 'Impossibile creare l’utenza.');
            }

            form.reset();
            alertBox.innerHTML = '<div class="alert alert-success mb-0">Utenza creata. Comunica le credenziali al dipendente in modo sicuro.</div>';
            await caricaUtenti();
        } catch (error) {
            alertBox.innerHTML = '';
            const message = document.createElement('div');
            message.className = 'alert alert-danger mb-0';
            message.textContent = error.message;
            alertBox.appendChild(message);
        } finally {
            window.impostaStatoInvioForm(form, false);
        }
    });
});
