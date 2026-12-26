#!/bin/sh
# DURG-CMS: copy the run-time source lists (written by durgctl into ./nginx, mounted
# read-only at /etc/nginx/durg) to where nginx reads them. nginx's "geo" block cannot
# include an optional file, so a missing or empty list must still give a valid file.
mkdir -p /etc/nginx/durg-run
if [ -f /etc/nginx/durg/exempt.conf ]; then
  grep -E '^[[:space:]]*([0-9a-fA-F:.]+)(/[0-9]{1,3})?[[:space:]]+0;[[:space:]]*$' /etc/nginx/durg/exempt.conf > /etc/nginx/durg-run/exempt.conf || true
else
  : > /etc/nginx/durg-run/exempt.conf
fi
