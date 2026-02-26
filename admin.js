jQuery(document).ready(function ($) {
  // Modal functionality
  var modal = $("#famous-searches-modal");
  var helpBtn = $("#famous-searches-help-btn");
  var closeBtn = $(".famous-searches-close, .famous-searches-close-btn");

  // Open modal
  helpBtn.on("click", function () {
    modal.fadeIn(200);
  });

  // Close modal
  closeBtn.on("click", function () {
    modal.fadeOut(200);
  });

  // Close when clicking outside
  $(window).on("click", function (e) {
    if ($(e.target).is(modal)) {
      modal.fadeOut(200);
    }
  });

  // Tab functionality
  $(".famous-searches-tablink").on("click", function () {
    var tabId = $(this).data("tab");

    // Remove active class from all tabs and contents
    $(".famous-searches-tablink").removeClass("active");
    $(".famous-searches-tabcontent").removeClass("active");

    // Add active class to clicked tab and corresponding content
    $(this).addClass("active");
    $("#" + tabId + "-tab").addClass("active");
  });

  // Copy to clipboard functionality
  $(".example-box code").each(function () {
    var $code = $(this);
    var $copyBtn = $('<button class="copy-btn">Copy</button>');

    $code.after($copyBtn);

    $copyBtn.on("click", function () {
      var text = $code.text().trim();

      // Create temporary textarea for copying
      var $temp = $("<textarea>");
      $("body").append($temp);
      $temp.val(text).select();

      try {
        var successful = document.execCommand("copy");
        if (successful) {
          $copyBtn.text("Copied!").addClass("copied");
          setTimeout(function () {
            $copyBtn.text("Copy").removeClass("copied");
          }, 2000);
        }
      } catch (err) {
        console.log("Failed to copy text: ", err);
      }

      $temp.remove();
    });
  });

  // Close modal with Escape key
  $(document).on("keyup", function (e) {
    if (e.key === "Escape") {
      modal.fadeOut(200);
    }
  });
});
