#!/usr/bin/env sh
# Check that a plugin ZIP has only files WordPress uses, and a readme.txt it can read.
set -eu

archive=$1
[ -f "$archive" ] || { echo "There's no ZIP at $archive." >&2; exit 1; }
slug=ran-emailoctopus-for-jetpack-forms

# Markdown and JSON are for this repository: the documentation, and the records of how files were built.
if unzip -Z1 "$archive" | grep -iE "^$slug/(vendor/|.*\.(md|markdown|json)$)" >&2; then
	echo 'WordPress never uses these files, so leave them out of the release archive.' >&2
	exit 1
fi

readme_bytes=$(unzip -p "$archive" "$slug/readme.txt" | wc -c | tr -d ' ')

if [ "$readme_bytes" -ge 10000 ]; then
	echo "readme.txt has $readme_bytes bytes. WordPress.org may not read one of 10,000 or more, so shorten its changelog." >&2
	exit 1
fi
