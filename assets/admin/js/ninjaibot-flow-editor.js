(function ($) {
  $(function () {
    function tr(text) {
      return (window.ninjaibotFlowI18n || {})[text] || text;
    }
    var table = $("#ninjaibot-flow-steps-table");
    if (!table.length) return;
    var panel = $(
      '<div class="ninjaibot-flow-test" hidden><h3>Try the flow</h3><p class="description">Local simulation: no messages or emails are sent. Restart after editing.</p><button type="button" class="button flow-restart">Restart</button><div class="flow-chat" aria-live="polite"></div><div class="flow-answer"></div></div>',
    ).appendTo("#live-preview .inside");
    panel.find("h3").text(tr("Try the flow"));
    panel
      .find(".description")
      .text(
        tr(
          "Local simulation: no messages or emails are sent. Restart after editing.",
        ),
      );
    panel.find(".flow-restart").text(tr("Restart"));
    var errorBox = $(
      '<div class="notice notice-error" role="alert" tabindex="-1" hidden></div>',
    ).prependTo("#ninjaibot-flow-fieldset");
    function rows() {
      return table.find(".ninjaibot-flow-step-row");
    }
    function field(row, name) {
      return row.find('[name="flow_steps_' + name + '[]"]');
    }
    function list(value) {
      return (value || "")
        .split(/\r?\n/)
        .map(function (s) {
          return s.trim();
        })
        .filter(Boolean);
    }
    function data() {
      return rows()
        .map(function () {
          var r = $(this),
            branches = {};
          list(field(r, "branches").val()).forEach(function (line) {
            var n = line.lastIndexOf(":");
            if (n > 0)
              branches[line.slice(0, n).trim()] = line.slice(n + 1).trim();
          });
          return {
            id: field(r, "id").val(),
            field: field(r, "field").val(),
            question: field(r, "question").val(),
            type: field(r, "input_type").val(),
            options: list(field(r, "options").val()),
            next: field(r, "next").val(),
            branches: branches,
          };
        })
        .get();
    }
    function destination(value, own, branch) {
      var select = $('<select class="flow-destination"></select>')
        .append(
          $("<option>")
            .val("")
            .text(branch ? tr("Use step destination") : tr("Next step")),
        )
        .append($("<option>").val("end").text(tr("Finish flow")));
      data().forEach(function (s, i) {
        select.append(
          $("<option>")
            .val(s.id)
            .text(i + 1 + ". " + (s.question || s.id)),
        );
      });
      if (
        value &&
        !select.find("option").filter(function () {
          return this.value === value;
        }).length
      )
        select.append(
          $("<option>")
            .val(value)
            .text(tr("Missing step: ") + value),
        );
      return select.val(value || "");
    }
    function enhance() {
      rows().each(function (i) {
        var r = $(this);
        if (!r.data("enhanced")) {
          r.data("enhanced", true);
          var header = $(
            '<td class="flow-card-header" colspan="8"><button type="button" class="flow-expand" aria-expanded="false"></button></td>',
          );
          r.prepend(header);
          field(r, "id")
            .attr("readonly", true)
            .closest("td")
            .addClass("flow-id-cell");
          ["field", "question", "input_type", "options", "next"].forEach(
            function (n) {
              var input = field(r, n);
              var label = {
                field: tr("Save answer as"),
                question: tr("Question"),
                input_type: tr("Answer type"),
                options: tr("Button labels (one per line)"),
                next: tr("After this step"),
              }[n];
              input.before($('<span class="flow-field-label">').text(label));
            },
          );
          field(r, "next").hide().siblings(".description").hide();
          field(r, "branches").hide().siblings(".description").hide();
          r.find(".ninjaibot-step-noopt-cell").attr("hidden", true);
          r.find(".flow-expand").on("click", function () {
            var open = !r.hasClass("flow-open");
            rows()
              .removeClass("flow-open")
              .find(".flow-expand")
              .attr("aria-expanded", "false");
            r.toggleClass("flow-open", open);
            $(this).attr("aria-expanded", String(open));
          });
        }
        r.find(".flow-expand").text(
          i + 1 + ". " + (field(r, "question").val() || tr("New question")),
        );
        var hiddenNext = field(r, "next"),
          old = r.find(".flow-next");
        old.remove();
        destination(hiddenNext.val(), field(r, "id").val(), false)
          .addClass("flow-next")
          .insertAfter(hiddenNext)
          .on("change", function () {
            hiddenNext.val(this.value).trigger("change");
          });
        var branchHost = r.find(".flow-branches");
        if (!branchHost.length)
          branchHost = $('<div class="flow-branches">').insertAfter(
            field(r, "branches"),
          );
        branchHost.empty();
        var step = data()[i];
        step.options.forEach(function (opt) {
          var label = $("<label>").text(opt + " → "),
            select = destination(step.branches[opt], step.id, true);
          label.append(select);
          branchHost.append(label);
          select.on("change", function () {
            var lines = [];
            branchHost.find("select").each(function (j) {
              if (this.value) lines.push(step.options[j] + ": " + this.value);
            });
            field(r, "branches").val(lines.join("\n")).trigger("change");
          });
        });
      });
    }
    function validate() {
      var steps = data(),
        ids = steps.map(function (s) {
          return s.id;
        }),
        fields = [],
        errors = [];
      steps.forEach(function (s, i) {
        var prefix = tr("Step") + " " + (i + 1) + ": ";
        if (!s.question.trim()) errors.push(prefix + tr("enter a question."));
        if (!s.id || ids.indexOf(s.id) !== i)
          errors.push(prefix + tr("duplicate or empty step ID."));
        if (!/^[a-z0-9_-]+$/.test(s.field) || fields.indexOf(s.field) !== -1)
          errors.push(
            prefix +
              tr(
                "use a unique field name (lowercase letters, numbers, _ or -).",
              ),
          );
        fields.push(s.field);
        if (
          s.type === "buttons" &&
          (!s.options.length || new Set(s.options).size !== s.options.length)
        )
          errors.push(prefix + tr("add distinct button labels."));
        [s.next].concat(Object.values(s.branches)).forEach(function (t) {
          if (t && t !== "end" && ids.indexOf(t) === -1)
            errors.push(prefix + tr("choose an existing destination."));
        });
      });
      errorBox.empty().prop("hidden", !errors.length);
      errors.forEach(function (e) {
        errorBox.append($("<p>").text(e));
      });
      return !errors.length;
    }
    table.on("input", 'textarea[name="flow_steps_question[]"]', function () {
      var r = $(this).closest("tr");
      r.find(".flow-expand").text(rows().index(r) + 1 + ". " + this.value);
    });
    table.on(
      "change",
      'textarea[name="flow_steps_options[]"], textarea[name="flow_steps_question[]"], select[name="flow_steps_input_type[]"]',
      enhance,
    );
    table.on("click", ".ninjaibot-remove-step", function () {
      setTimeout(enhance, 0);
    });
    $("#ninjaibot-add-flow-step").on("click", function () {
      enhance();
      rows()
        .removeClass("flow-open")
        .find(".flow-expand")
        .attr("aria-expanded", "false");
      rows()
        .last()
        .addClass("flow-open")
        .find(".flow-expand")
        .attr("aria-expanded", "true");
    });
    $("#block-form-section form").on("submit.flow", function (e) {
      if ($("#content_type").val() === "flow" && !validate()) {
        e.preventDefault();
        $(this).trigger("input");
        errorBox[0].focus();
      }
    });
    var snapshot = [],
      index = 0,
      turns = 0;
    function bubble(text, user) {
      $("<p>")
        .toggleClass("flow-user", !!user)
        .text(text)
        .appendTo(panel.find(".flow-chat"));
    }
    function show() {
      var answer = panel.find(".flow-answer").empty(),
        step = snapshot[index];
      if (!step) {
        bubble($("#flow_completion_message").val() || tr("Flow completed."));
        return;
      }
      if (++turns > 50) {
        bubble(tr("Simulation stopped after 50 steps. Check for a loop."));
        return;
      }
      bubble(step.question);
      function go(value) {
        bubble(value, true);
        var target = step.branches[value] || step.next;
        index =
          target === "end"
            ? snapshot.length
            : target
              ? snapshot.findIndex(function (s) {
                  return s.id === target;
                })
              : index + 1;
        show();
      }
      if (step.type === "buttons") {
        step.options.forEach(function (opt) {
          $('<button type="button" class="button">')
            .text(opt)
            .appendTo(answer)
            .on("click", function () {
              go(opt);
            });
        });
      } else {
        var form = $("<form>").appendTo(answer);
        $("<label>")
          .text(tr("Test answer") + " ")
          .append($('<input type="text" required>'))
          .appendTo(form);
        $('<button type="submit" class="button">')
          .text(tr("Continue"))
          .appendTo(form);
        form.on("submit", function (e) {
          e.preventDefault();
          e.stopPropagation();
          go(form.find("input").val());
        });
      }
    }
    panel.on("click", ".flow-restart", function () {
      if (!validate()) {
        errorBox[0].focus();
        return;
      }
      snapshot = data();
      index = 0;
      turns = 0;
      panel.find(".flow-chat,.flow-answer").empty();
      var intro = $("#flow_intro_message").val();
      if (intro) bubble(intro);
      show();
    });
    function mode() {
      var flow = $("#content_type").val() === "flow";
      panel.prop("hidden", !flow);
      $("#ninjaibot-block-preview-frame").prop("hidden", flow);
    }
    $("#content_type").on("change", mode);
    enhance();
    rows()
      .first()
      .addClass("flow-open")
      .find(".flow-expand")
      .attr("aria-expanded", "true");
    mode();
  });
})(jQuery);
