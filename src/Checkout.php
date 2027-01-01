<?php
declare(strict_types=1);
/*
 * This file is part of the CitOmni framework.
 * Low overhead, high performance, ready for anything.
 *
 * For more information, visit https://github.com/citomni
 *
 * Copyright (c) 2012-present Lars Grove Mortensen
 * SPDX-License-Identifier: MIT
 *
 * For full copyright, trademark, and license information,
 * please see the LICENSE file distributed with this source code.
 */

namespace CitOmni\Testing;

/**
 * Checkout: What git says about the code in a directory, as one line of what a run says about itself.
 *
 * Ties a run to commits, so that whoever passes its result on copies the facts. It is a part of the
 * runner and no tool for suites: Which directories a run has its code from, and what it does with
 * the lines, is left to Runner.
 *
 * Rules:
 * - Only read: Ask git for nothing that writes to a repository, also not to its index.
 * - Say of a directory only what git says of a repository of its own. Git answers for a directory
 *   without one too, with the commit of the repository around it.
 * - Never throw for what git does, and never wait for it without a deadline. A line can say that
 *   git is missing, why it fails, or that it does not answer.
 */
class Checkout {

	/** Hex digits that a line has of a commit and of a tree. */
	private const int DIGITS = 12;

	/** Seconds that git has to answer a question, about all directories together. */
	private const float PATIENCE = 30.0;

	/** Environment variables that lead git to another repository than the one in the directory it is started for. */
	private const array ELSEWHERE = ['GIT_ALTERNATE_OBJECT_DIRECTORIES', 'GIT_COMMON_DIR', 'GIT_DIR', 'GIT_INDEX_FILE', 'GIT_OBJECT_DIRECTORY', 'GIT_WORK_TREE'];


	/**
	 * Describe the code in some directories, in one line each.
	 *
	 * Behavior:
	 * - Every line begins with the name, and goes on with one of these:
	 *     - "@1a2b3c4d5e6f: clean, tree 6f5e4d3c2b1a", with the commit and its tree, when git finds
	 *       no changed and no untracked file.
	 *     - "@1a2b3c4d5e6f: 2 changed, 1 untracked", with the number of both, when it finds any.
	 *     - ": no commit yet, 2 changed, 1 untracked" for a repository without a commit.
	 *     - ": no checkout of its own" when the directory is not the root of a repository.
	 *     - ": git cannot be started", ": git failed: " with what git says, ": git does not answer",
	 *       or ": cannot be read" for the directory.
	 *
	 * Notes:
	 * - Files that git ignores do not count, and neither do changes that it has been told to overlook
	 *   with git update-index --assume-unchanged or --skip-worktree.
	 * - Git can run a filter that the repository has configured, to compare a file.
	 * - When git does not answer, the process that was started is killed, but not what it has started
	 *   itself: such a filter, or the git behind the launcher that Git for Windows puts on PATH.
	 *
	 * @param  array<string,string>  $names  Name of the code by its directory.
	 * @return list<string>  In the order of the directories.
	 */
	public static function describe(array $names): array {
		// -- 1. Find the repositories -------------------------------------
		$lines = [];
		$questions = [];

		foreach ($names as $directory => $name) {
			$entries = @\scandir($directory);
			$lines[$directory] = $name . ($entries === false ? ': cannot be read' : ': no checkout of its own');

			if ($entries !== false && \in_array('.git', $entries, true)) {
				// A config can hide untracked files, and then a changed working copy would be clean.
				$questions[$directory] = ['status', '--porcelain=v2', '--branch', '--untracked-files=all'];
			}
		}

		// -- 2. Ask for the commit and the changes ------------------------
		$states = [];

		foreach (self::git($questions) as $directory => [$answered, $text]) {
			if (!$answered) {
				$lines[$directory] = $names[$directory] . ': ' . $text;
				unset($questions[$directory]);

				continue;
			}

			// Without a commit, git says "(initial)" in its place.
			$commit = \preg_match('/^# branch\.oid ([0-9a-f]+)/m', $text, $m) === 1 ? $m[1] : null;
			$states[$directory] = [$commit, \preg_match_all('/^[12u] /m', $text), \preg_match_all('/^\? /m', $text)];
			$questions[$directory] = ['rev-parse', '--show-prefix', '--is-inside-work-tree', ...($commit === null ? [] : [$commit . '^{tree}'])];
		}

		// -- 3. Ask for the tree, and whether the repository is its own ---
		foreach (self::git($questions) as $directory => [$answered, $text]) {
			if (!$answered) {
				$lines[$directory] = $names[$directory] . ': ' . $text;

				continue;
			}

			// The place of the directory in the repository, "true" and the tree. Git can write a warning
			// before them and a trace after them.
			$found = \preg_match('/^(.*)\ntrue(?:\n([0-9a-f]+))?$/m', $text, $m) === 1;

			// Git passes over a .git that is no repository, and answers for the one around the directory.
			if (!$found || $m[1] !== '') {
				continue;
			}

			[$commit, $changed, $untracked] = $states[$directory];
			$clean = $commit !== null && $changed + $untracked === 0;
			// Not as git abbreviates them, because that depends on how many objects the repository has.
			$lines[$directory] = $names[$directory]
				. ($commit === null ? ': no commit yet, ' : '@' . \substr($commit, 0, self::DIGITS) . ': ')
				. ($clean ? 'clean, tree ' . \substr($m[2], 0, self::DIGITS) : "{$changed} changed, {$untracked} untracked");
		}

		return \array_values($lines);
	}


	/**
	 * Ask git one question about each of some directories.
	 *
	 * @param  array<string,list<string>>  $questions  Arguments for git by directory.
	 * @param  float  $patience  Seconds until git counts as one that does not answer.
	 * @return array<string,array{0:bool,1:string}>  By directory: true and the output of git, or false and why there is none.
	 */
	private static function git(array $questions, float $patience = self::PATIENCE): array {
		$environment = \array_diff_key(\getenv(), \array_flip(self::ELSEWHERE));
		$started = [];

		// All of them run at the same time, because a process is slow to start on Windows, and an app
		// can have thirty packages.
		foreach ($questions as $directory => $arguments) {
			// A file, because PHP cannot wait for a pipe with a deadline on Windows.
			$out = @\tmpfile();
			// A status writes the index without --no-optional-locks. With core.fsmonitor, it starts a
			// daemon that stays, or runs a program of the repository.
			$process = $out === false ? false : @\proc_open(['git', '-C', $directory, '--no-optional-locks', '-c', 'core.fsmonitor=false', ...$arguments], [0 => ['null'], 1 => $out, 2 => ['redirect', 1]], $pipes, null, $environment);
			$started[$directory] = [$process, $out];
		}

		$deadline = \hrtime(true) / 1e9 + $patience;
		$answers = [];

		foreach ($started as $directory => [$process, $out]) {
			// Where PHP forks to start a program, a missing one gives a process that ends with 127.
			$exit = $process === false ? 127 : self::await($process, $deadline);
			// PHP does not know that git has moved the position in the file, so it has to go back.
			$text = $out !== false && \rewind($out) ? (string)\stream_get_contents($out) : '';

			$answers[$directory] = match ($exit) {
				0       => [true, $text],
				127     => [false, 'git cannot be started'],
				null    => [false, 'git does not answer'],
				default => [false, 'git failed' . (\trim($text) === '' ? " with exit code {$exit}" : ': ' . \strtok($text, "\r\n"))],
			};
		}

		return $answers;
	}


	/**
	 * Wait for the end of a process.
	 *
	 * @param  resource  $process
	 * @param  float  $deadline  On the monotonic clock, in seconds. The process is killed then.
	 * @return int|null  Exit code, or null when the process was killed.
	 */
	private static function await($process, float $deadline): ?int {
		while (\proc_get_status($process)['running']) {
			if (\hrtime(true) / 1e9 > $deadline) {
				\proc_terminate($process, 9);

				return null;
			}

			\usleep(1_000);
		}

		return \proc_close($process);
	}


}
