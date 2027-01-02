// Samodejno pošiljanje obrazcev za iskanje in sortiranje (brez gumba "Filtriraj")
document.addEventListener('DOMContentLoaded', () => {
    const obrazec = document.querySelector('.filter-vrsta');
    if (!obrazec) return;

    const iskalnoPolje = obrazec.querySelector('input[name="iskanje"]');
    const izbire = obrazec.querySelectorAll('select');
    const kljucFokusa = 'fokus_iskanje_' + window.location.pathname;
    let casovnik = null;

    // Ob ponovnem nalaganju strani vrni fokus na konec iskalnega polja, če je uporabnik vanj tipkal
    if (iskalnoPolje && sessionStorage.getItem(kljucFokusa) === '1') {
        sessionStorage.removeItem(kljucFokusa);
        iskalnoPolje.focus();
        const dolzina = iskalnoPolje.value.length;
        iskalnoPolje.setSelectionRange(dolzina, dolzina);
    }

    // Pri spremembi kateregakoli padajočega seznama takoj pošlji obrazec
    izbire.forEach((select) => {
        select.addEventListener('change', () => {
            obrazec.submit();
        });
    });

    // Pri tipkanju počakaj 400 ms (debounce), da se stran ne osveži po vsaki črki
    if (iskalnoPolje) {
        iskalnoPolje.addEventListener('input', () => {
            clearTimeout(casovnik);
            casovnik = setTimeout(() => {
                sessionStorage.setItem(kljucFokusa, '1');
                obrazec.submit();
            }, 400);
        });
    }
});
