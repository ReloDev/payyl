(function ($) {
    "use strict";


    // Sidebar Toggler
    $('.sidebar-toggler').click(function () {
        $('.sidebar, .content').toggleClass("open");
        return false;
    });

    $('#date_debut,#date_fin').datepicker({
        'format': 'dd/mm/yyyy',
        //'startDate' : new Date(+new Date() + 86400000),
        'autoclose': true
    });

    //Popovers
    var popoverTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="popover"]'))
var popoverList = popoverTriggerList.map(function (popoverTriggerEl) {
  return new bootstrap.Popover(popoverTriggerEl)
});


$(".clickable-row").click(function() {
    window.location = $(this).data("href");
});

})(jQuery);

