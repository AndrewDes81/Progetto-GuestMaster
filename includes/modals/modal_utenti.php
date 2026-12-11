<div class="modal fade" id="utentiModal" tabindex="-1" aria-labelledby="utentiModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-light">
                <h5 class="modal-title fw-bold" id="utentiModalLabel">Gestione utenze dipendenti</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Chiudi"></button>
            </div>
            <div class="modal-body">
                <form id="formUtenteDipendente" class="row g-3">
                    <div class="col-md-4">
                        <label for="utenteNome" class="form-label">Nome</label>
                        <input id="utenteNome" name="nome" class="form-control" required>
                    </div>
                    <div class="col-md-4">
                        <label for="utenteEmail" class="form-label">Email</label>
                        <input id="utenteEmail" name="email" type="email" class="form-control" required>
                    </div>
                    <div class="col-md-4">
                        <label for="utentePassword" class="form-label">Password temporanea</label>
                        <input id="utentePassword" name="password" type="password" minlength="12" class="form-control" required>
                    </div>
                    <div class="col-12">
                        <div class="form-text">Il dipendente accede a tutte le tue strutture; importi e incassi sono nascosti. Usa una password di almeno 12 caratteri.</div>
                    </div>
                    <div class="col-12">
                        <button class="btn btn-primary" type="submit">Crea utenza</button>
                    </div>
                </form>
                <div id="utentiAlert" class="mt-3" role="status"></div>
                <hr>
                <h6 class="fw-bold">Dipendenti attivi</h6>
                <div id="listaUtentiDipendenti" class="list-group">
                    <div class="list-group-item text-muted">Caricamento...</div>
                </div>
            </div>
        </div>
    </div>
</div>
