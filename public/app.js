// Live preview and copy for the fill-in form, and confirmation before deleting.
(function () {
  "use strict";

  var data = document.getElementById("template");
  var preview = document.getElementById("preview");
  var missingNote = document.getElementById("missing");
  var copy = document.getElementById("copy");
  var pattern = /\{\{\s*([A-Za-z_][A-Za-z0-9_]*)\s*\}\}/g;

  function fields() {
    var values = {};
    document.querySelectorAll("[data-var]").forEach(function (field) {
      values[field.getAttribute("data-var")] = field.value;
    });
    return values;
  }

  // Same rules as the server: one pass, empty values stay as {{ name }} and are highlighted.
  function render() {
    if (!data || !preview) return "";
    var template = JSON.parse(data.textContent);
    var values = fields();
    var missing = {};
    var text = "";
    var last = 0;
    preview.textContent = "";
    template.replace(pattern, function (match, name, offset) {
      preview.appendChild(document.createTextNode(template.slice(last, offset)));
      text += template.slice(last, offset);
      if (values[name]) {
        preview.appendChild(document.createTextNode(values[name]));
        text += values[name];
      } else {
        var mark = document.createElement("mark");
        mark.textContent = match;
        preview.appendChild(mark);
        text += match;
        missing[name] = true;
      }
      last = offset + match.length;
      return match;
    });
    preview.appendChild(document.createTextNode(template.slice(last)));
    text += template.slice(last);
    var left = Object.keys(missing).length;
    if (missingNote) missingNote.textContent = left ? left + " left to fill in" : "";
    return text;
  }

  var form = document.getElementById("vars");
  if (form) {
    form.addEventListener("input", render);
    form.addEventListener("submit", function (event) { event.preventDefault(); });
  }
  render();

  if (copy) {
    copy.addEventListener("click", function () {
      var text = render();
      var done = function () {
        copy.textContent = "Copied";
        setTimeout(function () { copy.textContent = "Copy"; }, 1500);
      };
      if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(text).then(done, function () { fallback(text); done(); });
      } else {
        fallback(text);
        done();
      }
    });
  }

  function fallback(text) {
    var area = document.createElement("textarea");
    area.value = text;
    area.setAttribute("readonly", "");
    area.style.position = "fixed";
    area.style.opacity = "0";
    document.body.appendChild(area);
    area.select();
    document.execCommand("copy");
    document.body.removeChild(area);
  }

  document.querySelectorAll("form[data-confirm]").forEach(function (f) {
    f.addEventListener("submit", function (event) {
      if (!window.confirm(f.getAttribute("data-confirm"))) event.preventDefault();
    });
  });
})();
