/*
 * The search form at /search.php: grey out the options which do not apply to
 * the chosen field, such as the category when searching by committer.
 * See https://github.com/FreshPorts/freshports/issues/500
 *
 * This is only a help to the visitor.  www/search.php decides what is used,
 * and ignores, or replaces, whatever does not apply.  Without this script the
 * form still works.  When what search.php does with a field changes, change
 * it here too.
 *
 * A browser does not send an option which is greyed out, so search.php uses
 * its default.
 */
(function () {
   var form = document.forms.search;

   if (!form || !form.elements.stype) {
      return;
   }

   // the options some searches ignore, by the name each has in the form
   var OPTIONS = ['method', 'num', 'category', 'deleted', 'casesensitivity',
                  'orderby', 'orderbyupdown', 'include_src_commits', 'minimal',
                  'branch'];

   // these search commits, not ports, and take no notice of the options for ports
   var COMMITS = ['category', 'deleted', 'orderby', 'orderbyupdown', 'minimal',
                  'branch'];

   // full text searches: the words are looked up, not compared
   var FULLTEXT = ['method', 'category', 'casesensitivity'];

   // what each field ignores; a field which is not here ignores nothing
   var IGNORED = {
      'message_id':      OPTIONS,
      'committer':       COMMITS.concat('method', 'casesensitivity'),
      'commitmessage':   COMMITS,
      'tree':            COMMITS,
      'pkg-plist':       FULLTEXT,
      'pkg-message':     FULLTEXT,
      'uses':            FULLTEXT,
      'author_name':     ['minimal'],
      'author_email':    ['minimal'],
      'committer_name':  ['minimal'],
      'committer_email': ['minimal']
   };

   // the fields which can be searched by 'sounds like'
   var SOUNDEX = ['name', 'maintainer', 'committer', 'committer_name',
                  'committer_email', 'author_name', 'author_email'];

   function setDisabled(control, disabled) {
      control.disabled = disabled;

      // the words beside a checkbox or radio button
      var label = control.closest('label');
      if (label) {
         label.classList.toggle('option-disabled', disabled);
      }
   }

   function radio(value) {
      return form.querySelector('input[name="format"][value="' + value + '"]');
   }

   function update() {
      var stype   = form.elements.stype.value;
      var method  = form.elements.method;
      var soundex = method.querySelector('option[value="soundex"]');
      var depends = radio('depends');
      var ignored = (IGNORED[stype] || []).slice();

      // only a committer search asks whether to include src
      if (stype !== 'committer') {
         ignored.push('include_src_commits');
      }

      // search.php uses 'containing' instead
      soundex.disabled = SOUNDEX.indexOf(stype) === -1;
      if (soundex.disabled && method.value === 'soundex') {
         method.value = 'match';
      }

      // search.php refuses this format for anything but the port name
      setDisabled(depends, stype !== 'name');
      if (depends.disabled && depends.checked) {
         radio('html').checked = true;
      }
      ['html', 'plaintext'].forEach(function (value) {
         setDisabled(radio(value), stype === 'message_id');
      });

      if (depends.checked) {
         // the text is a list of ports, such as shells/bash, and each must match
         ignored.push('method', 'casesensitivity', 'minimal');
      } else if (method.value === 'soundex') {
         // sorted by how close the match is
         ignored.push('casesensitivity', 'orderby', 'orderbyupdown');
      } else if (stype === 'package' && method.value === 'exact') {
         ignored.push('casesensitivity');
      }

      OPTIONS.forEach(function (name) {
         var control = form.elements[name];
         // the category list is missing if its cache file is
         if (control) {
            setDisabled(control, ignored.indexOf(name) !== -1);
         }
      });
   }

   form.addEventListener('change', update);
   // pageshow, not load: after the Back button, the browser puts back what was
   // chosen before, without loading the page again
   window.addEventListener('pageshow', update);
   update();
})();
