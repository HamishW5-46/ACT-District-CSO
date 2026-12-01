(function ($) {
  'use strict';

  function clearDescription(form) {
    var panel = $(form).closest('.product').find('.aac-selected-variation').first();
    panel.prop('hidden', true);
    panel.find('.aac-selected-variation__title').empty();
    panel.find('.aac-selected-variation__content').empty();
  }

  function showDescription(form) {
    var $form = $(form);
    var panel = $form.closest('.product').find('.aac-selected-variation').first();
    var description = $form.find('.single_variation .woocommerce-variation-description').first();

    // Leave WooCommerce's default description intact if no destination exists.
    if (!panel.length) return;
    if (!description.length || !description.text().trim()) {
      clearDescription(form);
      return;
    }

    var selection = $form.find('.variations select').map(function () {
      return this.value ? $(this).find('option:selected').text() : null;
    }).get().join(' / ');

    panel.find('.aac-selected-variation__title').text(selection);
    // Move the original node; price, availability and purchase controls stay put.
    panel.find('.aac-selected-variation__content').empty().append(description.detach());
    panel.prop('hidden', false);
  }

  $(function () {
    $(document)
      .on('show_variation.aacProductDetails', '.variations_form', function () {
        showDescription(this);
      })
      .on('hide_variation.aacProductDetails reset_data.aacProductDetails', '.variations_form', function () {
        clearDescription(this);
      });

    // Handle preselected variations or scripts loaded after WooCommerce initialises.
    $('.variations_form').each(function () { showDescription(this); });
  });
})(jQuery);
