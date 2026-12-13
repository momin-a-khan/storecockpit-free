import { t } from '../i18n';
import { useApp } from '../context';
import { Icon } from '../components';
import { PreferenceRows } from '../shell/Preferences';

export function More() {
	const { navItems } = useApp();

	return (
		<>
			<div className="stcp-card stcp-list">
				{ navItems.map( ( item ) => (
					<a
						key={ item.route }
						className="stcp-row"
						href={ '#' + item.route }
					>
						<Icon name={ item.icon } size={ 22 } />
						<span className="stcp-row__main">{ item.label }</span>
					</a>
				) ) }
				{ window.STCP.adminUrl && (
					<a className="stcp-row" href={ window.STCP.adminUrl }>
						<Icon name="exit" size={ 22 } />
						<span className="stcp-row__main">
							{ t( 'backToAdmin' ) }
						</span>
					</a>
				) }
			</div>
			<h2 className="stcp-section-title">{ t( 'prefsTitle' ) }</h2>
			<div className="stcp-card stcp-list">
				<PreferenceRows />
			</div>
		</>
	);
}
