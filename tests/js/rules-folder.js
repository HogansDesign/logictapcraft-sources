// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

/**
 * A rules folder read from disk into what checkCases() takes, as an adopter's own Node code
 * would read it: each rule folder's rule_definition.json by its name, each cases/<TYPE>/<AREA>.json and
 * results/<TYPE>/<AREA>.json by 'TYPE/AREA'.
 */
import { existsSync, readdirSync, readFileSync } from 'node:fs';

const json = (url) => JSON.parse(readFileSync(url, 'utf8'));

/** Every <TYPE>/<AREA>.json under a folder of the rules folder, by 'TYPE/AREA'. */
function byPair(dir) {
    if (!existsSync(dir)) return {};
    const files = {};
    for (const type of readdirSync(dir).sort()) {
        for (const file of readdirSync(new URL(`${type}/`, dir)).sort()) {
            files[`${type}/${file.replace(/\.json$/, '')}`] = json(new URL(`${type}/${file}`, dir));
        }
    }
    return files;
}

/** @param {URL} root the rules folder, ending in / */
export function readRulesFolder(root) {
    const folders = {};
    for (const entry of readdirSync(root, { withFileTypes: true })) {
        const definition = new URL(`${entry.name}/rule_definition.json`, root);
        if (entry.isDirectory() && existsSync(definition)) folders[entry.name] = json(definition);
    }
    return { folders, cases: byPair(new URL('cases/', root)), results: byPair(new URL('results/', root)) };
}
