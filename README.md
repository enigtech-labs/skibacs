# SKIBACS plugins

Three WordPress plugins that a ski club uses to run its lodges and its ski
school. Each plugin adds its rules, administration pages and reports to a form
made with [Gravity Forms](https://www.gravityforms.com/).

| Folder | What it does |
|---|---|
| [gravity-forms-booking](gravity-forms-booking/README.md) | Books rooms and beds in a winter and a summer lodge |
| [gravity-group-lesson](gravity-group-lesson/README.md) | Registers students for group lessons |
| [gravity-private-lesson](gravity-private-lesson/README.md) | Registers private and household lessons |
| [skibacs-core](skibacs-core/SOURCE.md) | Shared classes, built into each plugin |

## What you need

- WordPress with PHP 8.3
- Gravity Forms, a commercial plugin that is **not included** here. The booking
  plugin also uses its Stripe add-on.
- Composer, and Node.js for the browser tests

The settings, prices and forms in the `sample/` folders are invented. They are
for building and testing. A real site needs its own settings and forms.

## Build and test

```sh
for plugin in gravity-forms-booking gravity-group-lesson gravity-private-lesson; do
  composer install --working-dir="$plugin"
done
script/build.sh
(cd gravity-forms-booking && composer test)
```

`script/build.sh` writes to the `build/` folder of each plugin. The plugins do
not work without it. More about testing is in the `docs/` folder of each plugin.

## Author and license

Alvin Yang. Licensed under the GNU General Public License, version 2 or (at your
option) any later version (`GPL-2.0-or-later`). See [LICENSE](LICENSE).
