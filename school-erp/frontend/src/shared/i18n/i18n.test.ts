import { afterEach, expect, it } from 'vitest';
import { z } from 'zod';
import catalogue from '../../../../docs/openapi.json';
import i18n from '.';
import en from './en.json';
import hi from './hi.json';

type Tree = { [key: string]: string | Tree };
const flatten = (tree: Tree, prefix = ''): [string, string][] => Object.entries(tree).flatMap(([key, value]) =>
  typeof value === 'string' ? [[prefix + key, value] as [string, string]] : flatten(value, `${prefix}${key}.`));
const placeholders = (text: string) => (text.match(/{{\w+}}/g) ?? []).sort();

afterEach(() => i18n.changeLanguage('en'));

it('has every text in both languages, with the same placeholders', () => {
  const english = flatten(en);
  const hindi = new Map(flatten(hi));
  expect([...hindi.keys()].sort()).toEqual(english.map(([key]) => key).sort());
  for (const [key, text] of english) {
    expect(hindi.get(key), key).toBeTruthy();
    expect(placeholders(hindi.get(key)!), key).toEqual(placeholders(text));
  }
});

it('names every permission a school role can hold', () => {
  const body = catalogue.paths['/roles'].post.requestBody.content['application/json'].schema as { $ref?: string };
  const name = body.$ref!.split('/').at(-1) as keyof typeof catalogue.components.schemas;
  const schema = catalogue.components.schemas[name] as unknown as { properties: { permissions: { items: { enum: string[] } } } };
  const permissions = schema.properties.permissions.items.enum;
  expect(permissions.length).toBeGreaterThan(100);
  expect(permissions.filter((permission) => !(permission.replaceAll('.', '__') in en.permissions))).toEqual([]);
});

it('explains form mistakes in the chosen language', async () => {
  const message = (schema: z.ZodType, value: unknown) => schema.safeParse(value).error?.issues[0]?.message;
  expect(message(z.string().min(1), '')).toBe('Fill this in.');
  expect(message(z.string().min(12), 'short')).toBe('Use at least 12 characters.');
  expect(message(z.email(), 'nope')).toBe(en.validation.email);
  await i18n.changeLanguage('hi');
  expect(message(z.string().min(1), '')).toBe(hi.validation.required);
});
