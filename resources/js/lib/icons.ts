import {
    Activity,
    Archive,
    ArrowDown,
    ArrowLeft,
    ArrowRight,
    ArrowUp,
    BookOpen,
    Box,
    Calendar,
    Check,
    ChartColumn,
    ChartLine,
    ChartPie,
    ChevronDown,
    CircleAlert,
    Clock,
    Copy,
    CreditCard,
    Database,
    DollarSign,
    Download,
    ExternalLink,
    Eye,
    FileText,
    Folder,
    Globe,
    History,
    Image,
    Info,
    LayoutDashboard,
    LayoutGrid,
    Link,
    List,
    LoaderCircle,
    LogIn,
    LogOut,
    Mail,
    Menu,
    MessageSquare,
    Minus,
    Moon,
    Package,
    Pencil,
    Percent,
    Play,
    Plus,
    RefreshCw,
    Save,
    ScrollText,
    Send,
    Settings,
    Share2,
    Shield,
    ShoppingCart,
    Star,
    Sun,
    Tag,
    Trash2,
    TrendingDown,
    TrendingUp,
    Truck,
    Upload,
    Users,
    X,
} from 'lucide-vue-next';
import { defineComponent, h, ref, type Component } from 'vue';
import { iconSet, loadIconSet } from '@/lib/iconSet';

/**
 * Icons drawn from the bundle. Any other Lucide name is drawn from the full set in dist/admin-icons.js, which loads
 * the first time such an icon is shown.
 */
const icons: Record<string, Component> = {
    activity: Activity,
    archive: Archive,
    'arrow-down': ArrowDown,
    'arrow-left': ArrowLeft,
    'arrow-right': ArrowRight,
    'arrow-up': ArrowUp,
    'book-open': BookOpen,
    box: Box,
    calendar: Calendar,
    check: Check,
    'chart-column': ChartColumn,
    'chart-line': ChartLine,
    'chart-pie': ChartPie,
    'chevron-down': ChevronDown,
    'circle-alert': CircleAlert,
    clock: Clock,
    copy: Copy,
    'credit-card': CreditCard,
    database: Database,
    'dollar-sign': DollarSign,
    download: Download,
    'external-link': ExternalLink,
    eye: Eye,
    'file-text': FileText,
    folder: Folder,
    globe: Globe,
    history: History,
    image: Image,
    info: Info,
    'layout-dashboard': LayoutDashboard,
    'layout-grid': LayoutGrid,
    link: Link,
    list: List,
    loader: LoaderCircle,
    'log-in': LogIn,
    'log-out': LogOut,
    mail: Mail,
    menu: Menu,
    'message-square': MessageSquare,
    minus: Minus,
    moon: Moon,
    package: Package,
    pencil: Pencil,
    percent: Percent,
    play: Play,
    plus: Plus,
    'refresh-cw': RefreshCw,
    save: Save,
    'scroll-text': ScrollText,
    send: Send,
    settings: Settings,
    share: Share2,
    shield: Shield,
    'shopping-cart': ShoppingCart,
    star: Star,
    sun: Sun,
    tag: Tag,
    trash: Trash2,
    'trending-down': TrendingDown,
    'trending-up': TrendingUp,
    truck: Truck,
    upload: Upload,
    users: Users,
    x: X,
};

const fromIconSet = new Map<string, Component>();

/**
 * An icon drawn from the full set. It takes the same space while the set loads, and shows layout-grid when the
 * set has no such name or cannot load.
 */
function iconSetComponent(name: string): Component {
    return defineComponent({
        name: 'AdminSetIcon',
        setup() {
            const failed = ref(false);

            if (!iconSet.value) {
                loadIconSet().catch(() => {
                    failed.value = true;
                });
            }

            return () => {
                const nodes = iconSet.value?.[name];

                if (failed.value || (iconSet.value && !nodes)) {
                    return h(LayoutGrid);
                }

                return h(
                    'svg',
                    {
                        xmlns: 'http://www.w3.org/2000/svg',
                        width: 24,
                        height: 24,
                        viewBox: '0 0 24 24',
                        fill: 'none',
                        stroke: 'currentColor',
                        'stroke-width': 2,
                        'stroke-linecap': 'round',
                        'stroke-linejoin': 'round',
                        class: `lucide lucide-${name}`,
                    },
                    (nodes ?? []).map(([tag, attributes]) => h(tag, attributes)),
                );
            };
        },
    });
}

/**
 * Get the component for a Lucide icon name. The same name always gets the same component, so it can be used with
 * `<component :is>` without re-rendering.
 */
export function resolveIcon(name: string): Component {
    const bundled = icons[name];

    if (bundled) {
        return bundled;
    }

    let component = fromIconSet.get(name);

    if (!component) {
        component = iconSetComponent(name);
        fromIconSet.set(name, component);
    }

    return component;
}

/** The name screen parts and plugins use, through window.Admin.icon. */
export const icon = resolveIcon;
