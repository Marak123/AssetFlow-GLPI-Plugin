/**
 * AssetFlow runner — unified cross-type search field.
 * External file (GLPI 11 CSP blocks inline JS). Turns any
 * <select class="af-combined"> into a select2 box that searches several item
 * types at once via front/search_items.php (value = "Itemtype:id").
 */
(function () {
    var $ = window.jQuery;
    if (!$) { return; }

    $(function () {
        $('.af-combined').each(function () {
            var el = $(this);
            if (el.data('afInit')) { return; }
            el.data('afInit', 1);

            el.select2({
                width: '100%',
                allowClear: true,
                multiple: el.attr('data-multiple') === '1',
                placeholder: el.attr('data-placeholder') || '',
                minimumInputLength: 0,
                language: {
                    searching: function () { return 'Szukam…'; },
                    noResults: function () { return 'Brak wyników'; },
                    inputTooShort: function () { return 'Wpisz, aby wyszukać…'; }
                },
                ajax: {
                    url: el.attr('data-url'),
                    dataType: 'json',
                    delay: 250,
                    data: function (params) {
                        return { types: el.attr('data-types') || '', q: params.term || '' };
                    },
                    processResults: function (data) {
                        return { results: (data && data.results) || [] };
                    },
                    cache: true
                }
            });
        });
    });
})();
