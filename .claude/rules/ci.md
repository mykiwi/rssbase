---
paths:
  - ".tangled/workflows/**"
  - ".castor/prod.php"
  - ".castor/qa.php"
  - ".castor/push.php"
  - ".castor/nix.php"
  - "flake.nix"
  - "infra/packages/**"
---

# CI, build and deploy

- A change meant to make the CI, the build or the deploy faster gives its numbers: `nix develop -c castor ci:timings`
  before and after, the median and the p90 of the step or the part that it touches, over 10 runs of the same kind (a push
  with the QA skipped is not a push with the QA run). Without them, say that the gain is not measured.
- No step of a workflow of Spindle ends on the builtin `exit`: on it, the login shell of the step runs the
  `/etc/bash_logout` of the image, which reads a variable that `set -u` finds unset, and the step fails. End the script on
  its last line, with an `if`, a `case` or a function.
- A step after the QA relies on nothing that the QA leaves behind (vendor, the server of Playwright, the databases): the
  CI skips the QA of a tree that a local QA noted (ADR-0003), and `prod:deploy` broke on that once.
