import app from 'flarum/forum/app';
import { extend, override } from 'flarum/common/extend';
import AvatarEditor from 'flarum/forum/components/AvatarEditor';
import Icon from 'flarum/common/components/Icon';

export { default as extend } from './extend';

const allowsUploads = () => !!app.forum.attribute('ianmGravatarAllowUploads');

app.initializers.add('ianm/gravatar', () => {
  // Without an uploaded avatar, AvatarEditor opens the file picker (on click)
  // instead of showing its menu, which holds the gravatar.com link.
  override(AvatarEditor.prototype, 'quickUpload', function () {});

  // Dropping a file calls upload() directly, bypassing the menu.
  override(AvatarEditor.prototype, 'upload', function (original, ...args) {
    if (allowsUploads()) return original(...args);
  });
  override(AvatarEditor.prototype, 'enableDragover', function (original, ...args) {
    if (allowsUploads()) return original(...args);
  });

  // A gravatar is an avatar, so show the edit icon rather than the "add avatar" one.
  extend(AvatarEditor.prototype, 'view', function (vdom) {
    if (this.loading || !this.attrs.user.gravatar()) return;

    const toggle = vdom.children.find((child) => child?.tag === 'button');

    if (!toggle) return;

    toggle.attrs.className = 'Dropdown-toggle';
    toggle.children = [<Icon name="fas fa-pencil-alt" />];
  });

  extend(AvatarEditor.prototype, 'controlItems', function (items) {
    const user = this.attrs.user;

    if (!allowsUploads()) items.remove('upload');

    if (user.gravatar()) {
      items.remove('remove');

      items.add(
        'gravatar',
        <a href="https://gravatar.com" target="_blank" class="hasIcon">
          <i class="icon fas fa-edit Button-icon"></i>
          <span class="Button-label">{app.translator.trans('ianm-gravatar.forum.settings.edit-gravatar')}</span>
        </a>
      );
    }
  });
});
