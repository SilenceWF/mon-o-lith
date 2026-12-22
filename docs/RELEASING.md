# Making a release (for maintainers)

A release is a **tag**. Pushing it builds and publishes everything; nothing is built by hand.

## Steps

1. **Finish the version**: the changelog heading is the version. `CHANGELOG.md` must start (below *Unreleased*) with `## X.Y.Z (date)`; the tag must be `vX.Y.Z` with the same numbers
   (the workflow refuses to publish if they differ). CI must be green on the commit.
2. **Tag that commit** and push the tag:

   ```bash
   git fetch origin && git tag -a vX.Y.Z <commit> -m "mon-o-lith X.Y.Z" && git push origin vX.Y.Z
   ```

3. The **Release** workflow (`.github/workflows/release.yml`) then:
   * builds `mon-o-lith-X.Y.Z.zip` with `scripts/build-release.sh --verify` (only files in git, the PHP libraries without development tools, the built CSS and JavaScript; it unpacks the zip,
     migrates a throw-away database and installs the demo company to prove it runs) and its `.sha256`;
   * builds the **demo image** and tries it over HTTP (`scripts/smoke-demo.sh`: sign in, the sample company is there, the main pages open), then the **production image**;
   * pushes both for **amd64 and arm64** to `ghcr.io/<owner>/mon-o-lith` (tags `X.Y.Z`, `X.Y` and `latest`) and `ghcr.io/<owner>/mon-o-lith-demo` (`X.Y.Z` and `latest`);
   * creates the **GitHub release** with the zip, the checksum and the changelog section of that version as the notes.

Running the workflow by hand (*Actions → Release → Run workflow*) does the building and trying but **publishes nothing**.

## Once, after the first release

* **Make the images public**: a package that GitHub's registry creates is private at first. *Your profile or organisation → Packages → mon-o-lith* (and *mon-o-lith-demo*) → *Package settings* → *Change visibility* → Public.
  Until then `docker run ghcr.io/…` asks for a login. Do it for both images.
* Link the packages to the repository (*Package settings → Connect repository*) so they show on its page.

## Building the zip on your own machine

```bash
scripts/build-release.sh dist --verify
```

Needs git, PHP 8.3, Composer, Node and `zip`, and a clean checkout (`ALLOW_DIRTY=1` to try it out with changes). It writes `dist/mon-o-lith-<version>.zip` and its checksum.

## What can go wrong

* *"The tag is v… but the newest version in CHANGELOG.md is …"*: the changelog was not updated for the version, or the tag has a typo. Delete the tag (`git push origin :refs/tags/vX.Y.Z`), fix, tag again.
* *The image push is refused*: the workflow needs the repository setting *Settings → Actions → General → Workflow permissions* to allow writes (the workflow asks for `packages: write` and `contents: write`).
* A Dockerfile change that breaks the image is caught earlier: CI builds both images and tries the demo on every push to `main` and every pull request, and builds the zip too (download it from the run's *Artifacts*, kept for a week, to try a build before tagging).
