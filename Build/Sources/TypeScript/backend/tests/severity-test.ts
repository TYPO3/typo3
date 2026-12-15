import Severity from '@typo3/backend/severity.js';
import { SeverityEnum } from '@typo3/backend/enum/severity.js';
import { expect } from '@open-wc/testing';
import type { } from 'mocha';

describe('@typo3/backend/severity-test', () => {
  describe('tests for fromValue', () => {
    it('resolves known severities', () => {
      expect(Severity.fromValue('-2')).to.equal(SeverityEnum.notice);
      expect(Severity.fromValue('1')).to.equal(SeverityEnum.warning);
      expect(Severity.fromValue('2')).to.equal(SeverityEnum.error);
    });
    it('falls back to warning for missing or unknown values', () => {
      expect(Severity.fromValue(undefined)).to.equal(SeverityEnum.warning);
      expect(Severity.fromValue('')).to.equal(SeverityEnum.warning);
      expect(Severity.fromValue('error')).to.equal(SeverityEnum.warning);
      expect(Severity.fromValue('42')).to.equal(SeverityEnum.warning);
    });
    it('falls back to a given severity', () => {
      expect(Severity.fromValue(undefined, SeverityEnum.info)).to.equal(SeverityEnum.info);
    });
  });
});
