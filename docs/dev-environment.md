# Dev environment

Development instance: `/Users/kamil/Work/PoC/v6d` (Ibexa Commerce 6.0.x-dev, Symfony 7.4). Never use `mcp_test` or `v600`.

## Installing the package on v6d

- `composer.json` has a path repository (`symlink: true`) and requires `ibexa/design-helse: @dev`, so `vendor/ibexa/design-helse` is a symlink to this repository.
- `composer.lock` is edited by hand (a full `composer require`/`update` takes too long on this instance). The `ibexa/design-helse` entry has `dist.type: path`, `transport-options.symlink: true`; the content-hash is left alone, so Composer prints a "lock file is not up to date" warning. That is accepted.
- Install with `composer install --no-scripts --ignore-platform-req=php`. The CLI PHP is 8.5, which some locked packages (phpspreadsheet) do not allow; the web server runs PHP 8.3. Run `php bin/console cache:clear --env=prod` afterwards.
- Flex does not register the bundle here, so `Ibexa\Bundle\DesignHelse\IbexaDesignHelseBundle` is added to `config/bundles.php` by hand.
- `config/packages/prototype_design_configuration.yaml` sets `site_group.design: helse`.
- `public/variables.scss` holds the Helse values (source: `docs/dev/helse-variables.scss`); the original is kept as `public/variables.scss.generator-default`.

## Local server

```bash
cd /Users/kamil/Work/PoC/v6d
symfony server:start -d --no-tls
```

- Site URL: http://127.0.0.1:8000 (PHP-FPM 8.3.36)
- Back office: http://127.0.0.1:8000/admin
- `.env.local` sets `APP_ENV=prod`, so clear the cache with `php bin/console cache:clear --env=prod`.

## Verifying the design list

```bash
php bin/console debug:config ibexa_design_engine design_list --env=dev
```

Expected: `helse: [helse_commerce, helse, storefront, standard]`. In the `prod` environment `debug:config` fails on this instance for every extension ("Adding definition to a compiled container"), so use `--env=dev` for it.

The front page returns 500 until the `helse` templates exist (`@helse/full/landing_page.html.twig` is not found); that is expected during the foundation phase.

## Styleguide route

`ibexa.json` copies `src/bundle/Resources/config/dist/routes.yaml` to `config/routes/prototype_design_helse.yaml` when the package is installed through Flex. Flex does not run on v6d, so copy it by hand after changing the route:

```bash
cp /Users/kamil/Work/Repositories/design-helse/src/bundle/Resources/config/dist/routes.yaml \
   /Users/kamil/Work/PoC/v6d/config/routes/prototype_design_helse.yaml
php bin/console cache:clear --env=prod
configName=ibexa yarn ibexa:dev   # also after any SCSS or JS change
```

The styleguide is at http://127.0.0.1:8000/en/_helse/styleguide (`/<siteaccess>/_helse/styleguide`). On v6d the unprefixed `/_helse/styleguide` also answers 200, because the default siteaccess matches it.
