import type { Component } from 'vue';
import AddressField from '@/fields/AddressField.vue';
import BelongsToField from '@/fields/BelongsToField.vue';
import BelongsToManyField from '@/fields/BelongsToManyField.vue';
import BelongsToManyPivotField from '@/fields/BelongsToManyPivotField.vue';
import BooleanField from '@/fields/BooleanField.vue';
import CodeField from '@/fields/CodeField.vue';
import ColorField from '@/fields/ColorField.vue';
import DateField from '@/fields/DateField.vue';
import DateRangeField from '@/fields/DateRangeField.vue';
import EmailField from '@/fields/EmailField.vue';
import FileField from '@/fields/FileField.vue';
import FileManagerField from '@/fields/FileManagerField.vue';
import GalleryField from '@/fields/GalleryField.vue';
import HasManyField from '@/fields/HasManyField.vue';
import HasOneField from '@/fields/HasOneField.vue';
import HiddenField from '@/fields/HiddenField.vue';
import IconField from '@/fields/IconField.vue';
import KeyValueField from '@/fields/KeyValueField.vue';
import LocationField from '@/fields/LocationField.vue';
import MarkdownField from '@/fields/MarkdownField.vue';
import MorphToField from '@/fields/MorphToField.vue';
import MediaField from '@/fields/MediaField.vue';
import MonthField from '@/fields/MonthField.vue';
import NumberField from '@/fields/NumberField.vue';
import PasswordField from '@/fields/PasswordField.vue';
import PermissionsField from '@/fields/PermissionsField.vue';
import PhoneField from '@/fields/PhoneField.vue';
import PriceField from '@/fields/PriceField.vue';
import RatingField from '@/fields/RatingField.vue';
import RepeaterField from '@/fields/RepeaterField.vue';
import RichTextField from '@/fields/RichTextField.vue';
import SecretField from '@/fields/SecretField.vue';
import SelectField from '@/fields/SelectField.vue';
import SliderField from '@/fields/SliderField.vue';
import SlugField from '@/fields/SlugField.vue';
import TagsField from '@/fields/TagsField.vue';
import TextareaField from '@/fields/TextareaField.vue';
import TextField from '@/fields/TextField.vue';
import TimeField from '@/fields/TimeField.vue';
import UrlField from '@/fields/UrlField.vue';

const fields = new Map<string, Component>();

/**
 * Register the Vue component that renders a field in every mode.
 */
export function registerField(name: string, component: Component): void {
    fields.set(name, component);
}

/**
 * Unknown components fall back to text, so a missing plugin never blanks a page.
 */
export function resolveField(name: string): Component {
    return fields.get(name) ?? TextField;
}

registerField('text', TextField);
registerField('textarea', TextareaField);
registerField('number', NumberField);
registerField('boolean', BooleanField);
registerField('select', SelectField);
registerField('color', ColorField);
registerField('date', DateField);
registerField('datetime', DateField);
registerField('belongs-to', BelongsToField);
registerField('belongs-to-many', BelongsToManyField);
registerField('morph-to', MorphToField);
registerField('file', FileField);
registerField('file-manager', FileManagerField);
registerField('media', MediaField);
registerField('password', PasswordField);
registerField('secret', SecretField);
registerField('rich-text', RichTextField);
registerField('email', EmailField);
registerField('url', UrlField);
registerField('slug', SlugField);
registerField('has-many', HasManyField);
registerField('morph-many', HasManyField);
registerField('has-one', HasOneField);
registerField('repeater', RepeaterField);
registerField('price', PriceField);
registerField('time', TimeField);
registerField('gallery', GalleryField);
registerField('permissions', PermissionsField);
registerField('phone', PhoneField);
registerField('hidden', HiddenField);
registerField('tags', TagsField);
registerField('key-value', KeyValueField);
registerField('rating', RatingField);
registerField('slider', SliderField);
registerField('month', MonthField);
registerField('belongs-to-many-pivot', BelongsToManyPivotField);
registerField('morph-one', HasOneField);
registerField('has-many-through', HasManyField);
registerField('has-one-through', HasOneField);
registerField('code', CodeField);
registerField('markdown', MarkdownField);
registerField('icon', IconField);
registerField('date-range', DateRangeField);
registerField('address', AddressField);
registerField('location', LocationField);
