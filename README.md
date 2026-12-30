# Cydia source

A Cydia source for my iOS 6 tweaks. Add this in Cydia under Manage > Sources:

    http://vusys.github.io/cydia

It loads on an iPhone 5 with iOS 6.1.4 and TLSFix. GitHub redirects to HTTPS, so if it won't load on another device,
download the `.deb` from the tweak's own releases page.

## How it works

`build.php` reads the GitHub releases of each repository in `tweaks.txt`, and makes the package list and a page of
release notes for each tweak. GitHub Actions runs it once a day and publishes the result to GitHub Pages. Drafts and
pre-releases are left out.

- **After releasing a tweak**, run `gh workflow run publish.yml -R Vusys/cydia`, or wait for the daily run.
- **To add a tweak**, add its repository to `tweaks.txt`. It has to be public, with a `.deb` on its releases.

GitHub stops daily runs after 60 days with no commits here. Turn them back on from the Actions tab.

To build it locally into `site/`, run `php build.php`. It needs PHP 8.3, `dpkg-dev`, and `gh` signed in.
