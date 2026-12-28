/**
 * Checks that the release workflows keep the safeguards they rely on, and that the check of
 * the plugin ZIP refuses what it should.
 *
 * It reads the workflow files as text, and doesn't run them.
 */
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import {
	cpSync,
	existsSync,
	mkdirSync,
	mkdtempSync,
	readFileSync,
	rmSync,
	writeFileSync,
} from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const root = new URL('../', import.meta.url);

/**
 * Reads a file from the repository.
 *
 * @param {string} path Path from the repository root.
 * @return {string} File contents.
 */
const read = (path) => readFileSync(new URL(path, root), 'utf8');
const release = read('.github/workflows/release-please.yml');
const deploy = read('.github/workflows/deploy-wordpress-org.yml');
const quality = read('.github/workflows/quality.yml');
const deployment = JSON.parse(read('wordpress-org/deployment.json'));

test('shared Profile B admits completed main Quality', () => {
	assert.match(release, /workflows: \[Quality\]/);
	assert.match(release, /branches: \[main\]/);
	assert.match(
		release,
		/release-profile-b\.yml@e2fb19244a301a62f8fae2a80536898adf21fe22/
	);
	assert.match(
		release,
		/artifact-prefix: ran-emailoctopus-for-jetpack-forms-release/
	);
	assert.doesNotMatch(release, /workflow_dispatch:|--clobber/);
	assert.equal(
		existsSync(new URL('.github/workflows/release-publisher.yml', root)),
		false
	);
	assert.equal(
		existsSync(new URL('scripts/release-recovery-contract.test.mjs', root)),
		false
	);
});

test('Release Please candidates exercise terminal and product Quality', () => {
	assert.match(quality, /github\.event_name == 'workflow_dispatch'/);
	assert.match(
		quality,
		/release-please--branches--main--components--ran-emailoctopus-for-jetpack-forms/
	);
	assert.match(quality, /RAN_SOURCE_SHA/);
	assert.match(quality, /name: quality\n\s+if:.*workflow_dispatch/);
	assert.match(quality, /ran-profile-b-promotion\.json/);
	assert.match(
		quality,
		/needs:\n\s+- baseline\n\s+- quality\n\s+- compatibility\n\s+- plugin-check/
	);
});

test('WordPress.org observes immutable releases', () => {
	assert.match(deploy, /workflows: \[Release Please\]/);
	assert.match(deploy, /\.immutable == true/);
	assert.match(deploy, /environment: wordpress-org/);
	assert.match(deploy, /needs\.contract\.outputs\.enabled == 'true'/);
	assert.doesNotMatch(deploy, /workflow_dispatch:|--allow-disabled/);
	assert.equal(deployment.enabled, false);
	assert.equal(deployment.syncListingAssets, false);
	assert.doesNotMatch(
		read('scripts/deploy-wordpress-org.sh'),
		/--allow-disabled/
	);
});

/**
 * Runs the archive check on a ZIP with a readme.txt and one other file.
 *
 * @param {string} path   Path of the other file inside the plugin's folder.
 * @param {string} readme Contents of readme.txt.
 * @return {{status: number, stderr: string}} Exit code and error text.
 */
function checkArchive(path, readme) {
	const slug = 'ran-emailoctopus-for-jetpack-forms';
	const directory = mkdtempSync(join(tmpdir(), 'ran-archive-'));

	try {
		for (const [name, contents] of [
			['readme.txt', readme],
			[path, 'text'],
		]) {
			const file = join(directory, slug, name);
			mkdirSync(dirname(file), { recursive: true });
			writeFileSync(file, contents);
		}

		spawnSync('zip', ['-rq', 'plugin.zip', slug], { cwd: directory });
		const { status, stderr } = spawnSync(
			'sh',
			[
				fileURLToPath(
					new URL('scripts/check-release-archive.sh', root)
				),
				join(directory, 'plugin.zip'),
			],
			{ encoding: 'utf8' }
		);
		return { status, stderr };
	} finally {
		rmSync(directory, { recursive: true });
	}
}

test('the plugin ZIP has no files WordPress never uses', () => {
	assert.equal(checkArchive('includes/Plugin.php', 'Text').status, 0);

	for (const path of [
		'README.md',
		'CHANGELOG.MD',
		'notes.markdown',
		'assets/ran-emailoctopus-ui.json',
		'includes/generated/ran-admin-shell.provenance.json',
	]) {
		const { status, stderr } = checkArchive(path, 'Text');
		assert.equal(status, 1, path);
		assert.match(stderr, /WordPress never uses these files/);
	}
});

test('readme.txt stays under 10,000 bytes', () => {
	assert.equal(checkArchive('LICENSE', 'a'.repeat(9999)).status, 0);
	assert.match(
		checkArchive('LICENSE', 'a'.repeat(10000)).stderr,
		/readme\.txt has 10000 bytes/
	);
});

/**
 * Runs the WordPress.org upload in a copy of the project, with stand-ins for `svn`, `git` and `sha256sum`.
 *
 * The `svn` checkout has `old.png` and `icon.png` in `assets/`, and the project only has `icon.png`.
 *
 * @return {{status: number, stderr: string, calls: string[]}} Exit code, error text and each `svn` command.
 */
function syncListingAssets() {
	const slug = 'ran-emailoctopus-for-jetpack-forms';
	const directory = mkdtempSync(join(tmpdir(), 'ran-deploy-'));
	const log = join(directory, 'svn.log');
	const commands = {
		git: 'echo same-commit',
		sha256sum: 'echo "checksum  $1"',
		svn: `echo "$*" >> "${log}"
case "$1" in
	checkout) mkdir -p "$3/trunk" "$3/assets"; touch "$3/assets/old.png" "$3/assets/icon.png" ;;
	status) [[ "$2" != */assets || -e "$2/old.png" ]] || echo "!       $2/old.png" ;;
	ls) exit 1 ;;
esac`,
	};

	try {
		cpSync(
			new URL('scripts/deploy-wordpress-org.sh', root),
			join(directory, 'scripts/deploy-wordpress-org.sh')
		);
		for (const [name, contents] of [
			[
				'wordpress-org/deployment.json',
				JSON.stringify({
					...deployment,
					enabled: true,
					syncListingAssets: true,
					wordpressOrgSlug: 'example',
				}),
			],
			['wordpress-org/assets/icon.png', 'picture'],
			[`${slug}.php`, '<?php\n/**\n * Version: 9.9.9\n */\n'],
			[`${slug}/${slug}.php`, '<?php\n/**\n * Version: 9.9.9\n */\n'],
			[`${slug}-9.9.9.zip.sha256`, `checksum  ${slug}-9.9.9.zip\n`],
		]) {
			mkdirSync(dirname(join(directory, name)), { recursive: true });
			writeFileSync(join(directory, name), contents);
		}
		for (const [name, script] of Object.entries(commands)) {
			mkdirSync(join(directory, 'bin'), { recursive: true });
			writeFileSync(
				join(directory, 'bin', name),
				`#!/usr/bin/env bash\n${script}\n`,
				{ mode: 0o755 }
			);
		}

		spawnSync('zip', ['-rq', `${slug}-9.9.9.zip`, slug], {
			cwd: directory,
		});
		const { status, stderr } = spawnSync(
			'bash',
			[
				'scripts/deploy-wordpress-org.sh',
				`${slug}-9.9.9.zip`,
				`${slug}-9.9.9.zip.sha256`,
				'v9.9.9',
				'--sync-assets',
			],
			{
				cwd: directory,
				encoding: 'utf8',
				env: {
					...process.env,
					PATH: `${join(directory, 'bin')}:${process.env.PATH}`,
					WORDPRESS_ORG_USERNAME: 'example',
					WORDPRESS_ORG_PASSWORD: 'example',
				},
			}
		);
		return { status, stderr, calls: readFileSync(log, 'utf8').split('\n') };
	} finally {
		rmSync(directory, { recursive: true });
	}
}

test('a listing picture deleted here is deleted from WordPress.org', () => {
	const { status, stderr, calls } = syncListingAssets();
	const removed = calls.filter((call) => call.startsWith('rm '));

	assert.equal(status, 0, stderr);
	assert.equal(removed.length, 1);
	assert.match(removed[0], /^rm --force \S+\/svn\/assets\/old\.png$/);
	assert.match(
		calls[calls.indexOf(removed[0]) + 1],
		/^add --force \S+\/svn\/assets /
	);
});
