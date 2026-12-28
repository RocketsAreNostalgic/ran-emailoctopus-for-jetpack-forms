/**
 * Checks that the release workflows keep the safeguards they rely on, and that the check of
 * the plugin ZIP refuses what it should.
 *
 * It reads the workflow files as text, and doesn't run them.
 */
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import {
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
