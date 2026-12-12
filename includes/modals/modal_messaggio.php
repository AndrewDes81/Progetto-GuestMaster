<dialog id="messaggioDialog" class="messaggio-dialog" role="alertdialog" aria-labelledby="messaggioTitolo" aria-describedby="messaggioTesto">
    <button type="button" class="btn-close messaggio-chiudi" id="messaggioChiudi" aria-label="Chiudi"></button>
    <div class="text-center">
        <div id="messaggioIcona" class="messaggio-icon mx-auto mb-3" aria-hidden="true"></div>
        <h2 id="messaggioTitolo" class="h5 fw-bold mb-2"></h2>
        <p id="messaggioTesto" class="text-secondary mb-0"></p>
    </div>
    <div class="messaggio-azioni">
        <button type="button" class="btn btn-outline-secondary" id="messaggioAnnulla">Annulla</button>
        <button type="button" class="btn btn-primary px-4" id="messaggioConferma">OK</button>
    </div>
</dialog>
