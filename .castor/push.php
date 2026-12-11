<?php

namespace push;

use Castor\Attribute\AsTask;
use Castor\Context;

use function Castor\context;
use function Castor\exit_code;
use function Castor\io;
use function Castor\run;

#[AsTask(
    name: 'push',
    namespace: '',
    description: 'Pushes the branch to tangled, whose CI deploys main, then to GitHub, after running the QA on a tree that has no note yet, and with the note, which lets the CI skip it',
)]
function push(): void
{
    $branch = \qa\git('branch', '--show-current') ?: throw new \RuntimeException('HEAD is detached: check out the branch to push.');
    $remotes = remotes();
    $head = \qa\git('rev-parse', 'HEAD');

    // Before a QA of a few minutes, rather than on a refused push after it.
    $behind = false;
    foreach ($remotes as $remote) {
        $pushed = pushed_commit($remote, $branch);
        if (null !== $pushed && $pushed !== $head && 0 !== exit_code(['git', 'merge-base', '--is-ancestor', $pushed, 'HEAD'], context: git_context())) {
            throw new \RuntimeException("{$remote} has commits of {$branch} that HEAD lacks: rebase on them first.");
        }
        $behind = $behind || $pushed !== $head;
    }
    if (!$behind) {
        io()->success("Nothing to push: tangled and GitHub have {$branch} at HEAD.");

        return;
    }

    $tree = \qa\git('rev-parse', 'HEAD^{tree}');
    if (!\qa\passed($tree)) {
        if (\qa\clean_tree() === $tree) {
            if (0 !== \qa\all()) {
                throw new \RuntimeException('The QA failed: nothing is pushed.');
            }
        } else {
            io()->warning('The checkout has changes: its QA cannot stand for the tree of HEAD, which the CI checks then.');
        }
    }

    // Without the QA of the CI, which fills the cache after a change of the flake, its deploy would build PHP and
    // FrankenPHP itself for about 9 minutes, close to the 15 minutes that the spindle gives a workflow.
    // The flake of the commit, which the CI builds, not the one of the checkout, which may hold changes.
    $flake = 'git+file://' . context()['root_dir'] . "?rev={$head}";
    if (\qa\passed($tree) && !\nix\in_cache($flake)) {
        io()->note('The dev shell or the downloads are missing from Cachix: pushing them first.');
        \nix\push_to_cache($flake);
    }

    // The note goes with the branch, so that the CI finds it. Forced: the notes only spare a QA, and one lost to
    // another machine costs the CI a QA, not a refused push.
    $notes = 0 === exit_code(['git', 'rev-parse', '--verify', '--quiet', \qa\NOTES_REF], context: git_context()->withQuiet());
    // The commit checked above, not the branch: another session may commit on it during the QA.
    $commit = "{$head}:refs/heads/{$branch}";
    run(
        ['git', 'push', '--atomic', $remotes['tangled'], $commit, ...$notes ? ['+' . \qa\NOTES_REF . ':' . \qa\NOTES_REF] : []],
        context: git_context(),
    );
    run(['git', 'push', $remotes['github'], $commit], context: git_context());

    // The CI of main builds the image of the commit some 40 s after the push, once its VM and the shell of the deploy
    // are ready: built here meanwhile, the image is in the cache first, most of the time. Otherwise the CI builds it,
    // so a failure here only warns: the branch is pushed already.
    if ('main' === $branch) {
        try {
            \nix\push_image_to_cache($flake);
        } catch (\RuntimeException $e) {
            io()->warning('The image is not in the cache, and the CI builds it: ' . strtok($e->getMessage(), "\n"));
        }
    }

    if (\qa\git('rev-parse', 'HEAD') !== $head) {
        io()->warning("{$branch} moved during castor push: the commits after {$head} stay local.");
    }
}

/**
 * The local names of the remotes of this repository on tangled and on GitHub, found by their address: a clone names
 * them as it likes, and may have others, such as a fork.
 *
 * @return array{tangled: string, github: string}
 */
function remotes(): array
{
    $repositories = [
        'tangled' => '#tangled\.(?:org|sh)[:/]mykiwi\.dev/rssbase\.io/?$#',
        'github' => '#github\.com[:/]mykiwi/rssbase(?:\.git)?/?$#',
    ];
    $remotes = [];
    foreach (explode("\n", \qa\git('remote', '-v')) as $line) {
        if (1 !== preg_match('/^(\S+)\s+(\S+)\s+\(push\)$/', $line, $remote)) {
            continue;
        }
        foreach ($repositories as $host => $repository) {
            if (1 === preg_match($repository, $remote[2])) {
                $remotes[$host] ??= $remote[1];
            }
        }
    }

    return [
        'tangled' => $remotes['tangled'] ?? throw new \RuntimeException('No remote leads to tangled.org:mykiwi.dev/rssbase.io.'),
        'github' => $remotes['github'] ?? throw new \RuntimeException('No remote leads to github.com/mykiwi/rssbase.'),
    ];
}

/**
 * The commit of the branch on the remote, or null when the remote does not have the branch yet.
 */
function pushed_commit(string $remote, string $branch): ?string
{
    if (0 !== exit_code(['git', 'fetch', '--quiet', $remote, $branch], context: git_context()->withQuiet())) {
        return null;
    }

    return \qa\git('rev-parse', 'FETCH_HEAD');
}

function git_context(): Context
{
    return context()->withWorkingDirectory(context()['root_dir']);
}
