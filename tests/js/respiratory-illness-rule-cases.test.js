// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

/** The worked rules in fixtures/respiratory-illness/ reach their cases, and the results PHP recorded, in the JS engine. */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { checkCases, formatReport } from '../../../logictapcraft/public/testing/ruleCases.js';
import { readRulesFolder } from './rules-folder.js';

test('respiratory illness › the worked rules reach their cases in the JS engine, on the results PHP recorded', async () => {
    const folder = readRulesFolder(new URL('../../fixtures/respiratory-illness/', import.meta.url));
    assert.equal(Object.keys(folder.folders).length, 5);
    const report = await checkCases(folder);
    assert.ok(report.ok, formatReport(report));
});
