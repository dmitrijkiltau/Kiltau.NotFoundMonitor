# Kiltau.NotFoundMonitor

A Neos backend module, *Management → Not found*, that lists requested addresses that don't exist, suggests a target page and creates the redirect.

![The list of missing addresses with filters on the left, suggested target pages and the redirect form of one address opened](Documentation/not-found-monitor.png)

## Setup

```bash
./flow doctrine:migrate
```

Run the cleanup daily:

```bash
./flow notfound:cleanup
```

It needs a redirect storage such as `neos/redirecthandler-databasestorage`, and MySQL or MariaDB. `Neos.RedirectHandler.UI` is not required. With it installed, the redirects can be edited there.

## What is recorded

A middleware runs after the one of `Neos.RedirectHandler`. A `GET` or `HEAD` request that routing did not match and no redirect answered is counted and passed on unchanged. Unknown and hidden pages are both of this kind.

| Rule | Detail |
|---|---|
| One entry per host and path | Repeated requests raise a counter. Slashes at both ends don't count |
| Query string | Removed from the path and the referrer |
| Personal data | No IP address, user agent or cookie is stored. User names and passwords are removed from referrers |
| Referrer | The latest one sent, a request without one keeps it |
| Ignored paths | By default `*.php`, `wp-*`, `.env*`, `.git` and `neos/*` |
| Length | Paths over 500 characters are not recorded |
| Size | At most 5,000 entries. When full, only the listed addresses are counted |
| Retention | `notfound:cleanup` removes entries not requested for 90 days |
| Failure | An error while recording is logged and does not affect the response |

A redirected address that is requested again becomes open, which shows that its redirect is gone. An ignored one stays ignored.

## Suggestions

The requested path is compared with the pages of the live site in the language of the path, which is told by its first segment. File extensions are left out, and `ü` equals `ue`. The first rule with a result wins:

1. A page with the same last segment in another place.
2. A page whose last segment differs only slightly.
3. A page whose last segment or title shares most of the words.

Without a result nothing is suggested. Any other page can be chosen, or a path or web address typed. Suggestions are computed when the module is opened.

A node type can be left out, as shortcuts are. The pages below are still suggested.

```yaml
'Vendor.Site:Document.NotFoundPage':
  options:
    notFoundMonitor:
      suggest: false
```

## Redirects

A redirect is created for the host of the entry, with status 301 or 302, and takes effect at once. The user is stored as its creator. Paths that the validation of `Neos.RedirectHandler` rejects are marked and can only be ignored or deleted.

## Access

| Privilege | Allows | Default role |
|---|---|---|
| `Kiltau.NotFoundMonitor:Backend.Module.Management.NotFoundMonitor` | Open the module | `Neos.Neos:AbstractEditor` |
| `Kiltau.NotFoundMonitor:Manage` | Create redirects, ignore and delete entries | `Neos.Neos:LivePublisher` |

## Configuration

```yaml
Kiltau:
  NotFoundMonitor:
    # shell patterns. With a slash compared with the whole path, without with every segment.
    # false records what a default pattern matches.
    ignoredPaths:
      '*.php': true
      'old-shop/*': true
    maximumRequests: 5000
    retentionDays: 90
```

## Limits

- Files that the web server answers itself never reach the module. Many configurations do that for scripts, styles, images and fonts.
- Responses served by a full page cache or CDN are not counted.
- A 404 that a controller returns for a matched route is not recorded.
- The host of a request is taken as sent. Configure the web server to answer only for your own hosts, so that others can't fill the list.
- Only pages in the live workspace are suggested.
- The module uses Fusion components that `neos/workspace-ui` marks as internal, so check it after Neos updates.

## Development

Fusion is in `NodeTypes/`: one prototype per file in `Component/<Name>/`, controller views in `Actions/`.

The sources of the styles and scripts are in `Resources/Private/`. The built files in `Resources/Public/` are committed, so that installations need no asset build. After changing a source, run in the package directory and commit the result:

```bash
npm install
npm run build
```

## License

[MIT](LICENSE)
