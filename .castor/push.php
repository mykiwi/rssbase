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
    if (\qa\passed($tree) && !\nix\in_cache()) {
        io()->note('The dev shell or the downloads are missing from Cachix: pushing them first.');
        \nix\cache();
    }

    // The note goes with the branch, so that the CI finds it. Forced: the notes only spare a QA, and one lost to
    // another machine costs the CI a QA, not a refused push.
    $notes = 0 === exit_code(['git', 'rev-parse', '--verify', '--quiet', \qa\NOTES_REF], context: git_context()->withQuiet());
    run(
        ['git', 'push', '--atomic', $remotes['tangled'], $branch, ...$notes ? ['+' . \qa\NOTES_REF . ':' . \qa\NOTES_REF] : []],
        context: git_context(),
    );
    run(['git', 'push', $remotes['github'], $branch], context: git_context());
}

/**
 * The local names of the remotes of tangled and GitHub, found by their address: a clone names them as it likes.
 *
 * @return array{tangled: string, github: string}
 */
function remotes(): array
{
    $remotes = [];
    foreach (explode("\n", \qa\git('remote', '-v')) as $line) {
        if (preg_match('/^(\S+)\s+\S*(tangled|github)\S*\s+\(push\)$/', $line, $match)) {
            $remotes[$match[2]] ??= $match[1];
        }
    }

    return [
        'tangled' => $remotes['tangled'] ?? throw new \RuntimeException('No remote leads to tangled.org.'),
        'github' => $remotes['github'] ?? throw new \RuntimeException('No remote leads to github.com.'),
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
